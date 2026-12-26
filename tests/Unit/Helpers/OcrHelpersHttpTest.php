<?php

namespace Tests\Unit\Helpers;

use Tests\TestCase;

class OcrHelpersHttpTest extends TestCase
{
    public function test_tesseract_http_available_checks_http_mode(): void
    {
        config(['ai-documents.ocr.tesseract_enabled' => true]);
        config(['ai-documents.ocr.tesseract_mode' => 'http']);
        config(['ai-documents.ocr.tesseract_http.host' => 'localhost']);
        config(['ai-documents.ocr.tesseract_http.port' => 9999]);

        // Mock will fail since no server is running
        $result = tesseract_is_available();

        $this->assertFalse($result);
    }

    public function test_invalid_tesseract_mode_returns_false(): void
    {
        config(['ai-documents.ocr.tesseract_enabled' => true]);
        config(['ai-documents.ocr.tesseract_mode' => 'invalid-mode']);

        $result = tesseract_is_available();

        $this->assertFalse($result);
    }
}
