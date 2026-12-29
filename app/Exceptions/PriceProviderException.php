<?php

namespace App\Exceptions;

use Exception;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Throwable;

class PriceProviderException extends Exception
{
    public function __construct(
        public readonly string $errorMessage,
        public readonly string $provider,
        public readonly ?string $investmentSymbol = null,
        ?Throwable $previous = null
    ) {
        parent::__construct(self::formatMessage($errorMessage, $provider, $investmentSymbol), 0, $previous);
    }

    /**
     * Describe a failed request without Guzzle's own message, which contains the full URL and
     * a part of the response, and so possibly an API key. For the same reason, don't pass the
     * Guzzle exception on as the previous one: the messages of previous exceptions are logged too.
     */
    public static function describeHttpFailure(GuzzleException $exception): string
    {
        if ($exception instanceof RequestException && $exception->getResponse() !== null) {
            return "HTTP status {$exception->getResponse()->getStatusCode()}";
        }

        $errno = $exception instanceof RequestException || $exception instanceof ConnectException
            ? (int) ($exception->getHandlerContext()['errno'] ?? 0)
            : 0;

        return $errno > 0
            ? "cURL error {$errno}: " . curl_strerror($errno)
            : class_basename($exception);
    }

    /**
     * @return array<string, string>
     */
    public function context(): array
    {
        $context = [
            'provider' => $this->provider,
            'error_message' => $this->errorMessage,
        ];

        if ($this->investmentSymbol !== null) {
            $context['investment_symbol'] = $this->investmentSymbol;
        }

        return $context;
    }

    private static function formatMessage(string $message, string $provider, ?string $investmentSymbol): string
    {
        $details = ["provider: {$provider}"];

        if ($investmentSymbol !== null) {
            $details[] = "symbol: {$investmentSymbol}";
        }

        return sprintf('%s [%s]', $message, implode(', ', $details));
    }
}
