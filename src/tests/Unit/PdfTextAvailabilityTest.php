<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\PdfText;

class PdfTextAvailabilityTest extends TestCase
{
    /** Document tests read printed text with pdftotext; without it they would silently test less. */
    public function test_pdftotext_is_installed_wherever_pdflatex_is(): void
    {
        if (! is_executable('/usr/bin/pdflatex')) {
            $this->markTestSkipped('No TeX here, so no document tests either.');
        }

        $this->assertTrue(PdfText::isAvailable(), 'Install poppler-utils next to TeX (Dockerfile, CI workflow).');
    }
}
