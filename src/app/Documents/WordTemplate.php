<?php

namespace App\Documents;

use PhpOffice\PhpWord\TemplateProcessor;

/**
 * A Word document from the secretariat (resources/templates) whose ${marks} are filled in. The values are
 * plain text: they are escaped for XML here, so an "&" in a name cannot break the document.
 */
final class WordTemplate implements FillableTemplate
{
    public function __construct(private readonly string $templatePath)
    {
    }

    public static function named(string $name): self
    {
        return new self(resource_path("templates/{$name}.docx"));
    }

    public function filledWith(array $values): string
    {
        $processor = new TemplateProcessor($this->templatePath);
        foreach ($values as $mark => $text) {
            $processor->setValue($mark, htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
        }

        return $processor->save();
    }

    public function extension(): string
    {
        return 'docx';
    }

    public function contentType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }
}
