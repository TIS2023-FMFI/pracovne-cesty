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
        if ($path === false || ! copy($this->templatePath, $path)) {
            throw new RuntimeException("The template {$this->templatePath} could not be copied.");
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("The template {$this->templatePath} is not a workbook.");
        }
        $strings = $zip->getFromName(self::STRINGS);
        $marks = array_map(static fn (string $mark) => '${'.$mark.'}', array_keys($values));
        $texts = array_map(static fn (string $text) => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8'), array_values($values));
        $zip->addFromString(self::STRINGS, str_replace($marks, $texts, (string) $strings));
        $zip->close();

        return $path;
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
