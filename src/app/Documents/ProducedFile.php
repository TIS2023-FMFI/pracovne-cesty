<?php

namespace App\Documents;

/** A document just printed, in a temporary file that whoever takes it deletes. */
final readonly class ProducedFile
{
    private const PDF_EXTENSION = 'pdf';

    private const PDF_CONTENT_TYPE = 'application/pdf';

    public function __construct(
        public string $path,
        public string $extension,
        public string $contentType,
    ) {}

    public static function pdf(string $path): self
    {
        return new self($path, self::PDF_EXTENSION, self::PDF_CONTENT_TYPE);
    }
}
