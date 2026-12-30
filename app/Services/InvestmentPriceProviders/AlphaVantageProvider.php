<?php

namespace App\Services\InvestmentPriceProviders;

use App\Contracts\InvestmentPriceProvider;
use App\Exceptions\InvalidPriceDataException;
use App\Exceptions\PriceProviderException;
use App\Models\Investment;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;
use JsonException;
use SensitiveParameter;

class AlphaVantageProvider implements InvestmentPriceProvider
{
    public function __construct(private Client $httpClient)
    {
    }

    public function fetchPrices(Investment $investment, ?Carbon $from = null, bool $refill = false): array
    {
        // Get 3 days data by default, assuming that scheduler is running
        if (! $from) {
            $from = Carbon::now()->subDays(3);
        }

        $resolvedApiKey = (string) ($investment->provider_credentials['api_key'] ?? '');

        try {
            $response = $this->httpClient->request(
                'GET',
                'https://www.alphavantage.co/query',
                [
                    'query' => [
                        'function' => 'TIME_SERIES_DAILY',
                        'datatype' => 'json',
                        'symbol' => $investment->symbol,
                        'apikey' => $resolvedApiKey,
                        'outputsize' => ($refill ? 'full' : 'compact'),
                    ],
                    'timeout' => 30,
                ]
            );

            $body = (string) $response->getBody();
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);

            // Validate response structure
            if (! isset($data->{'Time Series (Daily)'})) {
                // Check for error messages from API
                if (isset($data->{'Error Message'})) {
                    throw new InvalidPriceDataException(
                        'Alpha Vantage API error: ' . $this->redactKey((string) $data->{'Error Message'}, $resolvedApiKey),
                        'alpha_vantage',
                        $investment->symbol
                    );
                }

                if (isset($data->Note)) {
                    throw new PriceProviderException(
                        'Alpha Vantage rate limit: ' . $this->redactKey((string) $data->Note, $resolvedApiKey),
                        'alpha_vantage',
                        $investment->symbol
                    );
                }

                throw new InvalidPriceDataException(
                    'Missing Time Series data in Alpha Vantage response',
                    'alpha_vantage',
                    $investment->symbol
                );
            }

            $prices = [];
            foreach ($data->{'Time Series (Daily)'} as $date => $dailyData) {
                if ($from->gt(Carbon::createFromFormat('Y-m-d', $date))) {
                    continue;
                }

                // Validate that closing price exists
                if (! isset($dailyData->{'4. close'})) {
                    Log::warning("Missing closing price for {$investment->symbol} on {$date}");

                    continue;
                }

                $prices[] = [
                    'date' => $date,
                    'price' => (float) $dailyData->{'4. close'},
                ];
            }

            return $prices;
        } catch (GuzzleException $e) {
            Log::error("AlphaVantage HTTP error for {$investment->symbol}", [
                'exception' => PriceProviderException::describeHttpFailure($e),
                'code' => $e->getCode(),
            ]);

            throw new PriceProviderException(
                'Failed to fetch prices from Alpha Vantage: ' . PriceProviderException::describeHttpFailure($e),
                'alpha_vantage',
                $investment->symbol
            );
        } catch (JsonException $e) {
            Log::error("AlphaVantage JSON parsing error for {$investment->symbol}", [
                'exception' => $e->getMessage(),
            ]);

            throw new InvalidPriceDataException(
                "Invalid JSON response from Alpha Vantage: {$e->getMessage()}",
                'alpha_vantage',
                $investment->symbol,
                $e
            );
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(array $credentials): void
    {
        $apiKey = isset($credentials['api_key']) && is_string($credentials['api_key'])
            ? mb_trim($credentials['api_key'])
            : '';

        if ($apiKey === '') {
            throw new PriceProviderException(
                'Missing API key for Alpha Vantage.',
                'alpha_vantage'
            );
        }

        try {
            $response = $this->httpClient->request(
                'GET',
                'https://www.alphavantage.co/query',
                [
                    'query' => [
                        'function' => 'OVERVIEW',
                        'symbol' => 'IBM',
                        'apikey' => $apiKey,
                    ],
                    'timeout' => 15,
                ]
            );

            $body = (string) $response->getBody();
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);

            if (isset($data->{'Error Message'})) {
                throw new PriceProviderException(
                    'Alpha Vantage API error: ' . $this->redactKey((string) $data->{'Error Message'}, $apiKey),
                    'alpha_vantage'
                );
            }

            if (isset($data->Note)) {
                throw new PriceProviderException(
                    'Alpha Vantage rate limit: ' . $this->redactKey((string) $data->Note, $apiKey),
                    'alpha_vantage'
                );
            }

            if (! isset($data->Symbol) || ! is_string($data->Symbol) || mb_trim($data->Symbol) === '') {
                throw new PriceProviderException(
                    'Alpha Vantage validation failed: unexpected response payload.',
                    'alpha_vantage'
                );
            }
        } catch (GuzzleException $e) {
            throw new PriceProviderException(
                'Failed to validate Alpha Vantage credentials: ' . PriceProviderException::describeHttpFailure($e),
                'alpha_vantage'
            );
        } catch (JsonException $e) {
            throw new PriceProviderException(
                "Invalid JSON response from Alpha Vantage during credential validation: {$e->getMessage()}",
                'alpha_vantage',
                null,
                $e
            );
        }
    }

    /**
     * The API can repeat the key in its messages.
     */
    private function redactKey(string $message, #[SensitiveParameter] string $apiKey): string
    {
        return str_replace($apiKey, '***', $message);
    }

    public function getName(): string
    {
        return 'alpha_vantage';
    }

    public function getDisplayName(): string
    {
        return 'Alpha Vantage';
    }

    public function getDescription(): string
    {
        return __('Alpha Vantage provides free stock, forex and crypto price data.');
    }

    public function getInstructions(): string
    {
        return __('To use Alpha Vantage, you need to get an API key. The key is free, but you need to register on their website.');
    }

    /**
     * @return array<string, mixed>
     */
    public function getInvestmentSettingsSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getUserSettingsSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['api_key'],
            'properties' => [
                'api_key' => [
                    'type' => 'string',
                    'label' => __('API key'),
                    'minLength' => 8,
                    'maxLength' => 191,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getRateLimitPolicy(): array
    {
        return [
            'perSecond' => null,
            'perMinute' => 1,
            'perDay' => 20,
            'reserve' => 5,
            'overrideable' => true,
        ];
    }

    public function supportsHistoricalSync(): bool
    {
        return true;
    }
}
