<?php

use App\Models\GoogleDriveConfig;
use App\Models\User;
use App\Notifications\GoogleDriveImportFailed;
use App\Notifications\GoogleDriveImportSuccess;

function renderDriveMails(?string $folderName): array
{
    $user = User::factory()->make(['language' => 'en']);
    $config = GoogleDriveConfig::factory()->make(['user_id' => 1, 'folder_id' => 'folder123', 'folder_name' => $folderName]);

    return [
        (string) (new GoogleDriveImportSuccess($config, ['imported' => 1]))->toMail($user)->render(),
        (string) (new GoogleDriveImportFailed($config, 'secret error'))->toMail($user)->render(),
    ];
}

it('links to the Drive folder when it has no name', function () {
    foreach (renderDriveMails(null) as $html) {
        expect($html)->toMatch('~<a href="https://drive\.google\.com/drive/folders/folder123"[^>]*>your Google Drive folder</a>~')
            ->not->toContain('secret error');
    }
});

it('shows the folder name when there is one', function () {
    foreach (renderDriveMails('Receipts') as $html) {
        expect($html)->toContain('Receipts')->not->toContain('folder123');
    }
});

it('only promises processing when AI is enabled', function () {
    $user = User::factory()->make(['language' => 'en']);
    $config = GoogleDriveConfig::factory()->make(['user_id' => 1]);

    $mail = fn (bool $aiEnabled) => (string) (new GoogleDriveImportSuccess($config, ['imported' => 1], $aiEnabled))->toMail($user)->render();

    expect($mail(true))->toContain('processed in the background')->not->toContain('turned off')
        ->and($mail(false))->toContain('AI processing is turned off')->not->toContain('processed in the background');
});

it('asks to restart a failed manual sync instead of waiting for the scheduler', function () {
    $user = User::factory()->make(['language' => 'en']);
    $config = GoogleDriveConfig::factory()->make(['user_id' => 1, 'enabled' => true]);

    $mail = fn (bool $isManual) => (string) (new GoogleDriveImportFailed($config, 'error', $isManual))->toMail($user)->render();

    expect($mail(true))->toContain('start it again')->not->toContain('next scheduled run')
        ->and($mail(false))->toContain('next scheduled run');
});
