<?php

namespace Tests\Unit\Services;

use App\Services\GoogleDriveService;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class GoogleDriveServiceTest extends TestCase
{
    private GoogleDriveService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new GoogleDriveService();
    }

    // ===== isExcludedFromImport() - file exclusion logic =====

    #[DataProvider('importFileNames')]
    public function test_is_excluded_from_import(string $fileName, bool $excluded): void
    {
        $this->assertSame($excluded, $this->service->isExcludedFromImport($fileName));
    }

    public static function importFileNames(): array
    {
        return [
            'app marker file' => ['yaffa.txt', true],
            'app marker file is case-sensitive' => ['YAFFA.TXT', false],
            'processed prefix' => ['processed_receipt.pdf', true],
            'processed prefix on another extension' => ['processed_photo.jpg', true],
            'processed prefix is case-sensitive' => ['Processed_receipt.pdf', false],
            'processed inside the name' => ['my_processed_receipt.pdf', false],
            'processed as a suffix' => ['receipt_processed.pdf', false],
            'normal file' => ['receipt.pdf', false],
        ];
    }

    // ===== assertTrustedAuthEndpoints() - SSRF guard on service account JSON =====

    public function test_assert_trusted_auth_endpoints_allows_real_google_endpoints(): void
    {
        GoogleDriveService::assertTrustedAuthEndpoints([
            'token_uri' => 'https://oauth2.googleapis.com/token',
            'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
        ]);

        $this->addToAssertionCount(1);
    }

    public function test_assert_trusted_auth_endpoints_rejects_untrusted_token_uri(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('token_uri');

        GoogleDriveService::assertTrustedAuthEndpoints([
            'token_uri' => 'http://169.254.169.254/latest/meta-data/',
            'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
        ]);
    }

    public function test_assert_trusted_auth_endpoints_rejects_untrusted_auth_uri(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('auth_uri');

        GoogleDriveService::assertTrustedAuthEndpoints([
            'token_uri' => 'https://oauth2.googleapis.com/token',
            'auth_uri' => 'http://internal.attacker.example/oauth',
        ]);
    }

    public function test_assert_trusted_auth_endpoints_rejects_missing_uris(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GoogleDriveService::assertTrustedAuthEndpoints([]);
    }
}
