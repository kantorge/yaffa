<?php

use App\Models\AiDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Passes the MailHog check, but collects the rendered mails in memory
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'array', 'host' => 'mailhog']]);
    Mail::purge('smtp');
    $this->app->detectEnvironment(fn () => 'local');
});

it('sends every mail in the requested language and keeps no sample data', function () {
    $users = User::count();

    $this->artisan('app:mail:preview', ['language' => 'hu'])->assertSuccessful();

    $messages = Mail::mailer('smtp')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(16)
        ->and(User::count())->toBe($users)
        ->and(AiDocument::count())->toBe(0);

    foreach ($messages as $message) {
        expect($message->getOriginalMessage()->getHtmlBody())
            ->toContain('Kedves Preview')
            ->not->toContain('mail.');
    }
});

it('refuses to run outside a local MailHog setup', function (Closure $change) {
    $change($this->app);

    $this->artisan('app:mail:preview')->assertFailed();

    expect(Mail::mailer('smtp')->getSymfonyTransport()->messages())->toBeEmpty();
})->with([
    'production' => [fn ($app) => $app->detectEnvironment(fn () => 'production')],
    'another mail server' => [fn () => config(['mail.mailers.smtp.host' => 'smtp.example.com'])],
]);

it('rejects an unknown language', function () {
    $this->artisan('app:mail:preview', ['language' => 'xx'])->assertFailed();
});
