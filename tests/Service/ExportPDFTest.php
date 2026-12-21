<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ExportPDF;
use PHPUnit\Framework\TestCase;

final class ExportPDFTest extends TestCase
{
    private string $tempFile;

    protected function setUp(): void
    {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'rsd_pdf_').'.pdf';
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    public function testReturnsNullForEmptyFieldMap(): void
    {
        $pdf = new ExportPDF();

        self::assertNull($pdf->handler(''));
    }

    public function testReturnsNullForUnreadableFile(): void
    {
        $pdf = new ExportPDF();

        self::assertNull($pdf->handler('/nonexistent/path/missing_map.pdf'));
    }

    public function testStreamsPdfWithInlineDisposition(): void
    {
        $bytes = "%PDF-1.4\n%test\n%%EOF\n";
        file_put_contents($this->tempFile, $bytes);

        $pdf = new ExportPDF();
        $response = $pdf->handler($this->tempFile);

        self::assertNotNull($response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame(
            'inline; filename='.basename($this->tempFile),
            $response->headers->get('Content-Disposition'),
        );
        self::assertSame($bytes, $response->getContent());
    }
}
