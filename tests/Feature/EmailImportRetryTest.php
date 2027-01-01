<?php

use App\Events\EmailReceived;
use App\Listeners\CreateAiDocumentFromSource;
use App\Models\AiDocument;
use App\Models\AiDocumentFile;
use App\Models\ReceivedMail;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('throws a failed email import for a retry and leaves nothing behind', function () {
    Storage::fake('local');
    $mail = ReceivedMail::factory()->for(User::factory()->create())->create();
    $listener = new CreateAiDocumentFromSource();

    // Fails after the file is stored
    AiDocumentFile::creating(fn () => throw new RuntimeException('Database is gone'));

    try {
        expect(fn () => $listener->handleEmailReceived(new EmailReceived($mail)))
            ->toThrow(RuntimeException::class, 'Database is gone');
    } finally {
        AiDocumentFile::flushEventListeners();
    }

    expect(AiDocument::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $listener->handleEmailReceived(new EmailReceived($mail));

    expect(AiDocument::count())->toBe(1)
        ->and(AiDocumentFile::count())->toBe(1);
});
