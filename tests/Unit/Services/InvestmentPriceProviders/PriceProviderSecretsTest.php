<?php

use App\Contracts\InvestmentPriceProvider;
use App\Exceptions\PriceProviderException;
use App\Models\Investment;
use App\Services\InvestmentPriceProviders\AlphaVantageProvider;
use App\Services\InvestmentPriceProviders\GenericApiProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Psr\Http\Message\RequestInterface;

const FAKE_KEY = 'FAKEKEY123';

dataset('provider calls', [
    'Alpha Vantage prices' => [AlphaVantageProvider::class, 'fetchPrices', ['api_key' => FAKE_KEY]],
    'Alpha Vantage validation' => [AlphaVantageProvider::class, 'validateCredentials', ['api_key' => FAKE_KEY]],
    'Custom API, key in the query' => [GenericApiProvider::class, 'fetchPrices', [
        'endpoint_url' => 'https://8.8.8.8/prices',
        'query_json' => '{"token":"' . FAKE_KEY . '"}',
    ]],
    'Custom API, key in the path' => [GenericApiProvider::class, 'fetchPrices', [
        'endpoint_url' => 'https://8.8.8.8/' . FAKE_KEY . '/prices',
    ]],
]);

/**
 * Runs a call that must fail, and returns everything that could end up in a log.
 */
function failingProviderCall(string $class, string $method, array $credentials, Response|Closure $response): string
{
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message . json_encode($event->context);
    });

    /** @var InvestmentPriceProvider $provider */
    $provider = new $class(new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]));
    $investment = new Investment(['symbol' => 'AAPL']);
    $investment->provider_credentials = $credentials + ['date_path' => 'date', 'price_path' => 'close'];

    try {
        $provider->{$method}($method === 'fetchPrices' ? $investment : $credentials);
    } catch (PriceProviderException $exception) {
        // Includes the messages of the previous exceptions
        return $exception . json_encode($exception->context()) . implode("\n", $logged);
    }

    throw new RuntimeException('The call was expected to fail.');
}

it('keeps the key out of the errors when the server refuses the request', function (string $class, string $method, array $credentials) {
    $output = failingProviderCall($class, $method, $credentials, new Response(500, [], 'Bad key ' . FAKE_KEY));

    expect($output)->toContain('HTTP status 500')->not->toContain(FAKE_KEY);
})->with('provider calls');

it('keeps the key out of the errors when the connection fails', function (string $class, string $method, array $credentials) {
    $output = failingProviderCall($class, $method, $credentials, fn (RequestInterface $request) => throw new ConnectException(
        "cURL error 28: Timed out for {$request->getUri()}",
        $request,
        null,
        ['errno' => 28]
    ));

    expect($output)->toContain('cURL error 28')->not->toContain(FAKE_KEY);
})->with('provider calls');

it('redacts a key repeated in an Alpha Vantage message', function (string $method, string $field) {
    $output = failingProviderCall(
        AlphaVantageProvider::class,
        $method,
        ['api_key' => FAKE_KEY],
        new Response(200, [], json_encode([$field => 'Problem with ' . FAKE_KEY]))
    );

    expect($output)->toContain('Problem with ***')->not->toContain(FAKE_KEY);
})->with(['fetchPrices', 'validateCredentials'])->with(['Error Message', 'Note']);
