<?php

use App\Models\AiDocument;
use App\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    // A normal Mailpit configuration, but the SMTP transport collects the mails in memory
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'url' => null, 'host' => 'mailpit', 'port' => 1025]]);
    $transport = $this->transport = new ArrayTransport();
    Mail::extend('smtp', fn () => $transport);
    Mail::purge('smtp');
    $this->app->detectEnvironment(fn () => 'local');
});

it('sends every mail in the requested language and keeps no sample data', function () {
    $users = User::count();

    $this->artisan('app:mail:preview', ['language' => 'hu'])->assertSuccessful();

    $messages = $this->transport->messages();
    expect($messages)->toHaveCount(18)
        ->and(User::count())->toBe($users)
        ->and(AiDocument::count())->toBe(0);

    foreach ($messages as $message) {
        expect($message->getOriginalMessage()->getHtmlBody())
            ->toContain('Kedves Preview')
            ->not->toContain('mail.');
    }
});

it('refuses to run outside a local Mailpit setup', function (Closure $change) {
    $change($this->app);

    $this->artisan('app:mail:preview')->assertFailed();

    expect($this->transport->messages())->toBeEmpty();
})->with([
    'production' => [fn ($app) => $app->detectEnvironment(fn () => 'production')],
    'another mail server' => [fn () => config(['mail.mailers.smtp.host' => 'smtp.example.com'])],
    'a mail URL to another server' => [fn () => config(['mail.mailers.smtp.url' => 'smtp://user:pass@smtp.example.com:587'])],
    'a mail URL with another transport' => [fn () => config(['mail.mailers.smtp.url' => 'sendmail://mailpit'])],
]);

it('accepts a mail URL that points to Mailpit', function () {
    config(['mail.mailers.smtp.url' => 'smtp://mailpit:1025']);

    $this->artisan('app:mail:preview')->assertSuccessful();
});

it('rejects an unknown language', function () {
    $this->artisan('app:mail:preview', ['language' => 'xx'])->assertFailed();
});
