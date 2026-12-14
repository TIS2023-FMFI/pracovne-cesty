<?php

namespace App\Documents;

use RuntimeException;
use ZipArchive;

/**
 * An Excel workbook from the secretariat (resources/templates) whose ${marks} are filled in. The marks live in
 * the shared strings, so only that part is rewritten: the logo, the drawn shapes and the print settings stay
 * exactly as the secretariat made them (a spreadsheet library would rebuild the file and lose the shapes).
 */
final class SpreadsheetTemplate implements FillableTemplate
{
    private const STRINGS = 'xl/sharedStrings.xml';

    public function __construct(private readonly string $templatePath)
    {
    }

    public static function named(string $name): self
    {
        return new self(resource_path("templates/{$name}.xlsx"));
    }

    public function filledWith(array $values): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cesty-xlsx');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the workbook.');
        }

        try {
            $this->fillInto($path, $values);
        } catch (RuntimeException $e) {
            @unlink($path);
            throw $e;
        }

        return $path;
    }

    /** @param array<string, string> $values */
    private function fillInto(string $path, array $values): void
    {
        $zip = new ZipArchive();
        if (! copy($this->templatePath, $path) || $zip->open($path) !== true) {
            throw new RuntimeException("The template {$this->templatePath} could not be opened.");
        }
        $strings = $zip->getFromName(self::STRINGS);
        if ($strings === false) {
            $zip->close();
            throw new RuntimeException("The template {$this->templatePath} has no shared strings.");
        }

        // In one pass, so a typed text that looks like a mark is not replaced by a later one
        $replacements = [];
        foreach ($values as $mark => $text) {
            $replacements['${'.$mark.'}'] = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        }
        if (! $zip->addFromString(self::STRINGS, strtr($strings, $replacements)) || ! $zip->close()) {
            throw new RuntimeException('The filled workbook could not be written.');
        }
    }

    public function extension(): string
    {
        return 'xlsx';
    }

    public function contentType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }
}
