<?php

namespace App\Services;

use App\Exceptions\OcrUnavailableException;
use App\Models\AiDocument;
use App\Models\AiProviderConfig;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TextExtractionService
{
    private PdfExtractionService $pdfExtractionService;

    private OcrService $ocrService;

    public function __construct()
    {
        $this->pdfExtractionService = new PdfExtractionService();
        $this->ocrService = new OcrService();
    }

    /**
     * Extract text from a single file
     *
     * Routes to appropriate extraction method based on file type.
     *
     * @param string $filePath Relative path within storage
     * @param string $fileType File extension (pdf, txt, jpg, jpeg, png)
     * @param AiProviderConfig|null $visionConfig Optional config for Vision API fallback
     * @param  array<string, mixed>|null  $aiUserSettings  Optional resolved AI settings for per-user OCR/image behavior
     * @param  bool  $allowTesseract  False if only the given provider may read images
     * @return string Extracted text
     *
     * @throws OcrUnavailableException if images present but no OCR available
     * @throws Exception if extraction fails
     */
    public function extractFromFile(
        string $filePath,
        string $fileType,
        ?AiProviderConfig $visionConfig = null,
        ?array $aiUserSettings = null,
        bool $allowTesseract = true,
    ): string {
        $fileType = mb_strtolower($fileType);
        $fullPath = Storage::disk('local')->path($filePath);

        return match ($fileType) {
            'pdf' => $this->extractFromPdf($fullPath),
            'txt' => $this->extractFromText($fullPath),
            'jpg', 'jpeg', 'png' => $this->extractFromImage($fullPath, $visionConfig, $aiUserSettings, $allowTesseract),
            default => throw new Exception("Unsupported file type: {$fileType}"),
        };
    }

    /**
     * Extract text from a PDF file
     *
     * Always attempts extraction regardless of config.
     * If PDF has no extractable text (scanned image), it's treated as a failed extraction.
     *
     * @param string $fullPath Full file system path to PDF
     * @return string Extracted text (may be empty for scanned PDFs)
     *
     * @throws Exception if PDF cannot be read
     */
    private function extractFromPdf(string $fullPath): string
    {
        return $this->pdfExtractionService->extract($fullPath);
    }

    /**
     * Extract text from a plain text file
     *
     * @param string $fullPath Full file system path to text file
     * @return string File contents
     *
     * @throws Exception if file cannot be read
     */
    private function extractFromText(string $fullPath): string
    {
        try {
            $content = file_get_contents($fullPath);
            if ($content === false) {
                throw new Exception('Could not read file contents');
            }

            return $content;
        } catch (Exception $e) {
            Log::error("Text file extraction failed: {$e->getMessage()}");
            throw new Exception("Failed to extract text from file: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Extract text from an image using OCR
     *
     * Delegates to OcrService which handles Tesseract + Vision API fallback.
     *
     * @param string $fullPath Full file system path to image
     * @param AiProviderConfig|null $visionConfig Config for Vision API fallback
     * @param  array<string, mixed>|null  $aiUserSettings  Optional resolved AI settings for per-user OCR/image behavior
     * @param  bool  $allowTesseract  False if only the given provider may read images
     * @return string Extracted text
     *
     * @throws OcrUnavailableException if no OCR method available
     * @throws Exception if extraction fails
     */
    private function extractFromImage(string $fullPath, ?AiProviderConfig $visionConfig, ?array $aiUserSettings, bool $allowTesseract): string
    {
        return $this->ocrService->extract($fullPath, $visionConfig, $aiUserSettings, $allowTesseract);
    }

    /**
     * Check if document can be processed (has required OCR for images)
     */
    public function canProcess(AiDocument $document, ?AiProviderConfig $visionConfig = null): bool
    {
        $hasImages = $document->aiDocumentFiles()
            ->whereIn('file_type', ['jpg', 'jpeg', 'png'])
            ->exists();

        if (!$hasImages) {
            // No images, can always process
            return true;
        }

        // Has images - check if OCR is available
        return $this->ocrService->isAvailable($visionConfig);
    }
}
