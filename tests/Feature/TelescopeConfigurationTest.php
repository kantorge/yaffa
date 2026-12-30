<?php

use App\Providers\TelescopeServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\Watchers\ClientRequestWatcher;

it('keeps log entries and drops noise outside of the local environment', function () {
    $filter = end(Telescope::$filterUsing);

    expect($filter(IncomingEntry::make([])->type(EntryType::LOG)))->toBeTrue()
        ->and($filter(IncomingEntry::make([])->type(EntryType::CACHE)))->toBeFalse();
});

it('hides secrets from the recorded entries', function () {
    expect(Telescope::$hiddenRequestParameters)->toContain('password', 'current_password', '2fa_code', 'api_key')
        ->and(Telescope::$hiddenRequestHeaders)->toContain('authorization', 'cookie')
        ->and(Telescope::$hiddenResponseParameters)->toContain('token', 'recovery_codes');
});

it('prunes old entries even when Telescope is disabled', function () {
    config(['yaffa.runs_scheduler' => true, 'telescope.enabled' => false]);
    require base_path('routes/console.php');

    $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

    expect($commands)->toContain('telescope:prune --hours=168');
});

it('masks the AI provider keys in recorded client requests', function (string $environment) {
    $originalEnvironment = app()->environment();
    $statics = ['hiddenRequestHeaders', 'hiddenRequestParameters', 'hiddenResponseParameters', 'filterUsing', 'entriesQueue', 'shouldRecord'];
    $originals = array_map(fn (string $name) => Telescope::${$name}, array_combine($statics, $statics));

    try {
        // Start from Telescope's own defaults, as the test application has already registered the provider
        Telescope::$hiddenRequestHeaders = ['authorization', 'php-auth-pw'];
        app()->detectEnvironment(fn () => $environment);
        (new TelescopeServiceProvider(app()))->register();

        // Outside of local, client requests are kept only with a monitored tag
        Telescope::$filterUsing = [];
        Telescope::$entriesQueue = [];
        Telescope::$shouldRecord = true;
        (new ClientRequestWatcher())->register(app());

        Http::fake();
        Http::withHeaders(['x-goog-api-key' => 'fake-gemini-key'])->get('https://gemini.example.com');
        Http::withHeaders(['X-Api-Key' => 'fake-anthropic-key'])->get('https://anthropic.example.com');

        $entries = collect(Telescope::$entriesQueue)->where('type', EntryType::CLIENT_REQUEST)->values();
    } finally {
        app()->detectEnvironment(fn () => $originalEnvironment);
        foreach ($originals as $name => $value) {
            Telescope::${$name} = $value;
        }
    }

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->content['headers']['x-goog-api-key'])->toBe('********')
        ->and($entries[1]->content['headers']['x-api-key'])->toBe('********')
        ->and($entries->pluck('content')->toJson())->not->toContain('fake-');
})->with(['local', 'production']);
