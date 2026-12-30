<?php

use App\Jobs\ProcessGoogleDriveConfigJob;
use App\Models\GoogleDriveConfig;
use App\Models\User;
use App\Services\GoogleDriveService;
use Illuminate\Support\Facades\Queue;

const DRIVE_SETTINGS_URL = '/user/ai-settings';

beforeEach(function () {
    // The settings are not available in sandbox mode
    config(['yaffa.sandbox_mode' => false]);
    // Tests must not call Google, neither from the page nor from the sync job
    Queue::fake();
    $this->mock(GoogleDriveService::class, function ($mock) {
        $mock->shouldReceive('testConnection', 'getFolderName')->andThrow(new Exception('Invalid credentials'));
    });

    $this->user = User::factory()->create(['language' => 'en', 'email_verified_at' => now()]);
    $this->actingAs($this->user);
});

function driveServiceAccountJson(string $project = 'test-project', string $email = 'test@test-project.iam.gserviceaccount.com'): string
{
    return json_encode([
        'type' => 'service_account',
        'project_id' => $project,
        'private_key_id' => 'key123',
        'private_key' => "-----BEGIN PRIVATE KEY-----\ntest\n-----END PRIVATE KEY-----",
        'client_email' => $email,
        'client_id' => '123456789',
        'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function driveSettingsReady(object $page): void
{
    test()->waitUntil($page, "document.querySelector('#googleDriveConfigForm')");
    test()->waitForTextIn($page, 'body', 'Google Drive configuration');
}

function driveSettingsOpenForm(object $page): void
{
    test()->waitUntil($page, "document.querySelector('[dusk=\"button-add-google-drive\"]')");
    $page->click('[dusk="button-add-google-drive"]');
    test()->waitUntil($page, "document.querySelector('#service_account_json')");
}

it('opens the form for a new Google Drive configuration', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $page->assertSee('No Google Drive configuration yet.')
        ->assertSeeIn('[dusk="button-add-google-drive"]', 'Add Google Drive');
    driveSettingsOpenForm($page);

    $page->assertVisible('#service_account_json')
        ->assertVisible('#folder_id')
        ->assertVisible('#sync_interval_minutes')
        ->assertVisible('#enabled')
        ->assertVisible('[dusk="button-cancel-add-google-drive"]')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('extracts the folder ID from a pasted folder URL', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);

    // The value is normalized when the field loses the focus
    $page->type('#folder_id', 'https://drive.google.com/drive/folders/1abcdefg123456-FOLDER_ID_HERE')
        ->click('#service_account_json');
    $this->waitUntil($page, "document.querySelector('#folder_id').value === '1abcdefg123456-FOLDER_ID_HERE'");

    $page->type('#folder_id', 'simple-folder-id')
        ->click('#service_account_json')
        ->assertValue('#folder_id', 'simple-folder-id')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('saves new service account credentials and does not show them', function () {
    $config = GoogleDriveConfig::factory()->create([
        'user_id' => $this->user->id,
        'service_account_json' => driveServiceAccountJson(),
        'folder_id' => 'test-folder-id',
    ]);
    $newJson = driveServiceAccountJson('new-project', 'new@new-project.iam.gserviceaccount.com');

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitUntil($page, "document.querySelector('#service_account_json')");
    $page->type('#service_account_json', $newJson)
        ->click('[dusk="button-save-google-drive"]');

    $this->waitForTextIn($page, '.toast.bg-success', 'Google Drive configuration updated');
    $this->waitForTextIn($page, '[dusk="service-account-email"]', 'new@new-project.iam.gserviceaccount.com');
    $page->assertValue('#service_account_json', '')
        ->assertNoJavaScriptErrors();
    expect($config->fresh())
        ->service_account_json->toBe($newJson)
        ->service_account_email->toBe('new@new-project.iam.gserviceaccount.com');
})->group('extended');

it('shows the error of a failed connection test', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', driveServiceAccountJson())
        ->type('#folder_id', 'invalid-folder-id')
        ->click('[dusk="button-test-google-drive"]');

    $this->waitForTextIn($page, '#googleDriveConfigForm .alert-danger', 'Invalid credentials');
})->group('extended');

it('clears the Google Drive form on cancel', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', driveServiceAccountJson())
        ->type('#folder_id', 'test-folder-id')
        ->click('[dusk="button-cancel-add-google-drive"]');
    $this->waitUntil($page, "!document.querySelector('#folder_id')");

    driveSettingsOpenForm($page);
    $page->assertValue('#folder_id', '')
        ->assertValue('#service_account_json', '')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('creates, updates and deletes the Google Drive configuration', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', driveServiceAccountJson())
        ->type('#folder_id', 'folder-id-1')
        ->click('[dusk="button-save-google-drive"]');
    $this->waitForTextIn($page, '.toast-container', 'Google Drive configuration created');
    // The form shows the saved configuration, except the credentials
    $this->waitForTextIn($page, '[dusk="service-account-email"]', 'test@test-project.iam.gserviceaccount.com');
    $page->assertValue('#folder_id', 'folder-id-1')
        ->assertValue('#service_account_json', '');

    $page->type('#folder_id', 'folder-id-2')
        ->click('[dusk="button-save-google-drive"]');
    $this->waitForTextIn($page, '.toast-container', 'Google Drive configuration updated');
    expect(GoogleDriveConfig::where('user_id', $this->user->id)->sole()->folder_id)->toBe('folder-id-2');

    $page->click('[dusk="button-delete-google-drive"]');
    $this->confirmSwal($page);
    $this->waitForTextIn($page, '.toast-container', 'Google Drive configuration deleted');
    $this->assertDatabaseMissing('google_drive_configs', ['user_id' => $this->user->id]);

    $page->refresh();
    $this->waitForTextIn($page, 'body', 'No Google Drive configuration yet.');
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('reports invalid credentials as a validation error', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', 'invalid json')
        ->type('#folder_id', 'test-folder-id')
        ->click('[dusk="button-save-google-drive"]');

    $this->waitForTextIn($page, '.toast.bg-danger', 'Validation failed. Please check the form for errors.');
    $this->assertDatabaseMissing('google_drive_configs', ['user_id' => $this->user->id]);
})->group('extended');

it('offers a manual sync for a saved configuration', function () {
    GoogleDriveConfig::factory()->create(['user_id' => $this->user->id]);

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitForTextIn($page, '[dusk="button-sync-google-drive"]', 'Manual sync');
    $page->assertVisible('[dusk="button-sync-google-drive"]')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('queues a manual sync', function () {
    GoogleDriveConfig::factory()->create(['user_id' => $this->user->id, 'enabled' => true]);

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitUntil($page, "document.querySelector('[dusk=\"button-sync-google-drive\"]')");
    $page->click('[dusk="button-sync-google-drive"]');

    $this->waitForTextIn($page, '.toast-container', 'Google Drive sync has been queued');
    Queue::assertPushed(ProcessGoogleDriveConfigJob::class, 1);
})->group('extended');

it('does not queue a manual sync for a disabled configuration', function () {
    GoogleDriveConfig::factory()->create(['user_id' => $this->user->id, 'enabled' => false]);

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitUntil($page, "document.querySelector('[dusk=\"button-sync-google-drive\"]')");
    $page->click('[dusk="button-sync-google-drive"]');

    $this->waitForTextIn($page, '.toast.bg-danger', 'Could not start the sync. Please try again.');
    Queue::assertNotPushed(ProcessGoogleDriveConfigJob::class);
})->group('extended');

it('saves the sync interval', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', driveServiceAccountJson())
        ->type('#folder_id', 'test-folder-id')
        ->type('#sync_interval_minutes', '45')
        ->click('[dusk="button-save-google-drive"]');

    $this->waitForTextIn($page, '.toast.bg-success', 'Google Drive configuration created');
    expect(GoogleDriveConfig::where('user_id', $this->user->id)->sole()->sync_interval_minutes)->toBe(45);
})->group('extended');

it('saves a disabled configuration', function () {
    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    driveSettingsOpenForm($page);
    $page->type('#service_account_json', driveServiceAccountJson())
        ->type('#folder_id', 'test-folder-id')
        ->assertChecked('#enabled')
        ->click('#enabled')
        ->assertNotChecked('#enabled')
        ->click('[dusk="button-save-google-drive"]');

    $this->waitForTextIn($page, '.toast.bg-success', 'Google Drive configuration created');
    expect(GoogleDriveConfig::where('user_id', $this->user->id)->sole()->enabled)->toBeFalse();
})->group('extended');

it('shows when the folder was never synced', function () {
    GoogleDriveConfig::factory()->create(['user_id' => $this->user->id, 'last_sync_at' => null]);

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitForTextIn($page, '[dusk="last-sync-at"]', 'Never');
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('shows the last sync error', function () {
    GoogleDriveConfig::factory()->create(['user_id' => $this->user->id, 'last_error' => 'Test error message']);

    $page = visit(DRIVE_SETTINGS_URL);
    driveSettingsReady($page);
    $this->waitForTextIn($page, '#googleDriveConfigForm', 'Test error message');
    $page->assertSee('Test error message')
        ->assertNoJavaScriptErrors();
})->group('extended');
