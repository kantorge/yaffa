<?php

namespace App\Services;

use App\Exceptions\OcrUnavailableException;
use App\Models\AiProviderConfig;
use Exception;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;
use Prism\Prism\ValueObjects\Media\Image;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class OcrService
{
    private ImagePreprocessingService $imagePreprocessingService;

    private const DEFAULT_OCR_LANGUAGE = 'eng';

    public function __construct()
    {
        $this->imagePreprocessingService = new ImagePreprocessingService();
    }

    /**
     * Extract text from an image using OCR
     *
     * Attempts extraction in order of preference:
     * 1. Tesseract OCR (if allowed and available) - uses original resolution
     * 2. Vision AI (if the provider can read images) - uses resized image
     * 3. Throws OcrUnavailableException
     *
     * @param string $filePath Full file path to the image
     * @param AiProviderConfig|null $visionConfig Provider that may read the image, if any
     * @param array<string, mixed>|null $aiUserSettings Resolved per-user AI settings
     * @param bool $allowTesseract False if the user chose this provider only: its failure is then final
     * @return string Extracted text from the image
     *
     * @throws OcrUnavailableException if no allowed OCR method is available, or the only allowed one failed
     * @throws Exception if OCR processing fails
     */
    public function extract(
        string $filePath,
        ?AiProviderConfig $visionConfig = null,
        ?array $aiUserSettings = null,
        bool $allowTesseract = true,
    ): string {
        $triedTesseract = $allowTesseract && tesseract_is_available();
        $tesseractError = null;

        // Try Tesseract first (local, cheapest)
        if ($triedTesseract) {
            try {
                $text = $this->extractWithTesseract($filePath, $aiUserSettings);
                if ($text) {
                    return $text;
                }
            } catch (Exception $e) {
                $tesseractError = $e;
                Log::warning("Tesseract extraction failed: {$e->getMessage()}, falling back to Vision API if available");
            }
        }

        // Fall back to Vision AI
        if ($visionConfig?->canReadImages()) {
            try {
                return $this->extractWithVisionApi($filePath, $visionConfig, $aiUserSettings);
            } catch (Exception $e) {
                Log::error("Vision API extraction failed: {$e->getMessage()}");

                throw $allowTesseract
                    ? $e
                    : new OcrUnavailableException("Reading an image with {$visionConfig->label()} failed: {$e->getMessage()}", previous: $e);
            }
        }

        throw new OcrUnavailableException(match (true) {
            ! $allowTesseract => ($visionConfig?->label() ?? 'The AI provider') . ' is selected for reading images, but it cannot read them. '
                . 'Please check the provider and the AI tasks in your settings.',
            $triedTesseract => 'Tesseract could not read an image of the document.',
            default => 'Document contains images that require OCR processing, but Tesseract is not available, and there is '
                . 'no AI provider to read them. Please check the providers and the AI tasks in your settings.',
        }, previous: $tesseractError);
    }

    /**
     * Extract text from image using Tesseract OCR
     *
     * Routes to binary or HTTP implementation based on configuration.
     * Uses original image resolution for best accuracy.
     *
     * @param string $filePath Full file path to the image
     * @return string Extracted text
     *
     * @throws Exception if Tesseract fails
     */
    private function extractWithTesseract(string $filePath, ?array $aiUserSettings = null): string
    {
        $mode = config('ai-documents.ocr.tesseract_mode', 'binary');
        $language = $this->resolveOcrLanguage($aiUserSettings);
        $preparedFilePath = $this->prepareImageForTesseract($filePath, $aiUserSettings);

        try {
            return match ($mode) {
                'http' => $this->extractWithTesseractHttp($preparedFilePath, $language),
                'binary' => $this->extractWithTesseractBinary($preparedFilePath, $language),
                default => throw new Exception("Unknown Tesseract mode: {$mode}"),
            };
        } finally {
            if ($preparedFilePath !== $filePath) {
                $this->imagePreprocessingService->cleanup($preparedFilePath);
            }
        }
    }

    /**
     * Extract text from image using local Tesseract binary
     *
     * @param string $filePath Full file path to the image
     * @return string Extracted text
     *
     * @throws Exception if Tesseract fails
     */
    private function extractWithTesseractBinary(string $filePath, string $language): string
    {
        try {
            $tesseractPath = config('ai-documents.ocr.tesseract_binary.path');

            $process = new Process([$tesseractPath, $filePath, 'stdout', '-l', $language]);
            $process->setTimeout(30); // Tesseract can take time on large images
            $process->run();

            if (! $process->isSuccessful()) {
                throw new ProcessFailedException($process);
            }

            $output = $process->getOutput();

            Log::info("Tesseract binary extracted " . mb_strlen($output) . " characters from image");
            Log::debug("Tesseract binary raw output: " . $output);

            return $output;
        } catch (ProcessFailedException $e) {
            Log::error("Tesseract process failed: {$e->getMessage()}");
            throw new Exception("Tesseract OCR extraction failed: {$e->getMessage()}", 0, $e);
        } catch (Exception $e) {
            Log::error("Tesseract binary extraction error: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Extract text from image using remote Tesseract HTTP service
     *
     * Communicates with Tesseract running in a separate Docker container
     * via HTTP API.
     *
     * @param string $filePath Full file path to the image
     * @return string Extracted text
     *
     * @throws Exception if Tesseract HTTP service fails
     */
    private function extractWithTesseractHttp(string $filePath, string $language): string
    {
        try {
            $host = config('ai-documents.ocr.tesseract_http.host');
            $port = config('ai-documents.ocr.tesseract_http.port');
            $timeout = (int) config('ai-documents.ocr.tesseract_http.timeout', 30);
            $endpoint = config('ai-documents.ocr.tesseract_http.endpoint', '/api/v1/ocr');

            $url = "http://{$host}:{$port}{$endpoint}";

            // Read image and convert to base64
            $imageData = file_get_contents($filePath);
            if ($imageData === false) {
                throw new Exception("Failed to read image file: {$filePath}");
            }

            $imageBase64 = base64_encode($imageData);

            // Make HTTP request to Tesseract server
            $client = new HttpClient(['timeout' => $timeout]);

            $response = $client->post($url, [
                'json' => [
                    'image_base64' => $imageBase64,
                    'language' => $language,
                ],
            ]);

            $result = json_decode((string) $response->getBody(), true);

            if (! is_array($result)) {
                throw new Exception('Invalid response from Tesseract server');
            }

            if (($result['status'] ?? null) === 'success') {
                $text = $result['text'] ?? '';
                Log::info("Tesseract HTTP extracted " . mb_strlen($text) . " characters from image");
                Log::debug("Tesseract HTTP raw response: " . json_encode($result));
                Log::debug("Extracted text: " . $text);

                return $text;
            }

            $errorMsg = $result['message'] ?? 'Unknown OCR error';
            throw new Exception("Tesseract OCR error: {$errorMsg}");
        } catch (ConnectException $e) {
            Log::error("Tesseract HTTP connection failed: {$e->getMessage()}");
            throw new Exception("Tesseract server unreachable at http://{$host}:{$port}", 0, $e);
        } catch (RequestException $e) {
            Log::error("Tesseract HTTP request failed: {$e->getMessage()}");
            throw new Exception("Tesseract HTTP request failed: {$e->getMessage()}", 0, $e);
        } catch (Exception $e) {
            Log::error("Tesseract HTTP extraction error: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Extract text from image using Vision AI (OpenAI/Gemini)
     *
     * Resizes image to maximum 2048px dimension to reduce API token costs.
     *
     * @param string $filePath Full file path to the image
     * @param AiProviderConfig $config User's AI provider configuration
     * @return string Extracted text from image
     *
     * @throws Exception if Vision API call fails
     * @throws ClientExceptionInterface if HTTP request fails
     */
    private function extractWithVisionApi(string $filePath, AiProviderConfig $config, ?array $aiUserSettings = null): string
    {
        $resizedPath = $filePath;

        try {
            // Resize image for Vision API (reduces token costs)
            $resizedPath = $this->imagePreprocessingService->resizeForVisionApi(
                filePath: $filePath,
                maxWidth: $this->resolveIntSetting($aiUserSettings, 'image_max_width_vision'),
                maxHeight: $this->resolveIntSetting($aiUserSettings, 'image_max_height_vision'),
                quality: $this->resolveIntSetting($aiUserSettings, 'image_quality_vision'),
            );

            // Build vision prompt
            $prompt = 'Please extract all text from this image. Return ONLY the extracted text, nothing else. Ignore any non-text content or hand-writing.';

            // Call Vision AI provider using Prism with Image value object
            $response = \Prism\Prism\Facades\Prism::text()
                ->using($config->prismProvider(), $config->model)
                ->usingProviderConfig($config->prismConfig())
                ->withClientOptions($config->prismClientOptions())
                ->withPrompt($prompt, [Image::fromLocalPath($resizedPath)])
                ->asText();

            AiProviderConfig::assertPrismResponseUsable($response->finishReason);

            $text = $response->text;

            Log::info("Vision API extracted " . mb_strlen($text) . " characters from image");
            Log::debug("Vision API raw response: " . json_encode($response));
            Log::debug("Extracted text: " . $text);

            return $text;
        } catch (ClientExceptionInterface $e) {
            Log::error("Vision API HTTP request failed: {$e->getMessage()}");
            throw new Exception("Vision API request failed: {$e->getMessage()}", 0, $e);
        } catch (Exception $e) {
            Log::error("Vision API extraction failed: {$e->getMessage()}");
            throw $e;
        } finally {
            // Clean up temporary resized image
            if ($resizedPath !== $filePath) {
                $this->imagePreprocessingService->cleanup($resizedPath);
            }
        }
    }

    /**
     * Check if OCR is available for this document
     */
    public function isAvailable(?AiProviderConfig $visionConfig = null): bool
    {
        $tesseractAvailable = tesseract_is_available();
        $visionAvailable = (bool) $visionConfig?->canReadImages();

        return $tesseractAvailable || $visionAvailable;
    }

    /**
     * @param  array<string, mixed>|null  $aiUserSettings
     */
    private function prepareImageForTesseract(string $filePath, ?array $aiUserSettings = null): string
    {
        $maxWidth = $this->resolveIntSetting($aiUserSettings, 'image_max_width_tesseract');
        $maxHeight = $this->resolveIntSetting($aiUserSettings, 'image_max_height_tesseract');

        if ($maxWidth === null && $maxHeight === null) {
            return $filePath;
        }

        $preparedPath = $this->imagePreprocessingService->resizeForTesseract($filePath, $maxWidth, $maxHeight);

        if ($preparedPath !== $filePath) {
            Log::warning('Image downscaled before Tesseract OCR based on user settings', [
                'max_width' => $maxWidth,
                'max_height' => $maxHeight,
                'file_path' => $filePath,
            ]);
        }

        return $preparedPath;
    }

    /**
     * @param  array<string, mixed>|null  $aiUserSettings
     */
    private function resolveOcrLanguage(?array $aiUserSettings = null): string
    {
        $language = $aiUserSettings['ocr_language'] ?? self::DEFAULT_OCR_LANGUAGE;

        if (! is_string($language) || $language === '') {
            return self::DEFAULT_OCR_LANGUAGE;
        }

        return $language;
    }

    /**
     * @param  array<string, mixed>|null  $aiUserSettings
     */
    private function resolveIntSetting(?array $aiUserSettings, string $key): ?int
    {
        if (! is_array($aiUserSettings)) {
            return null;
        }

        if (! array_key_exists($key, $aiUserSettings) || $aiUserSettings[$key] === null) {
            return null;
        }

        return (int) $aiUserSettings[$key];
    }
}
