<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * The text of a PDF the application sent, so tests can check what a printed document says.
 * Uses pdftotext (poppler-utils).
 */
final class PdfText
{
    private const PDFTOTEXT = '/usr/bin/pdftotext';

    public static function isAvailable(): bool
    {
        return is_executable(self::PDFTOTEXT);
    }

    /**
     * Reads the downloaded PDF, deletes it (LaraTeX would only do so at the end of the test run)
     * and returns its text with whitespace collapsed to single spaces.
     */
    public static function of(TestResponse $response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $process = new Process([self::PDFTOTEXT, '-layout', $path, '-']);
            $process->mustRun();
        } finally {
            @unlink($path);
        }

        $text = preg_replace('/\s+/u', ' ', $process->getOutput());
        if ($text === null) {
            throw new RuntimeException('The PDF text is not valid UTF-8.');
        }

        return $text;
    }
}
