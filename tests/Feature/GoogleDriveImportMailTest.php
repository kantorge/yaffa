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
