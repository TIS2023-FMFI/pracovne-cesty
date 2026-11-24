<?php

namespace App\Documents;

/**
 * A document from the secretariat whose ${marks} are filled in: the control sheet in Word, the payment
 * order in Excel. The controller sends whichever it gets the same way.
 */
interface FillableTemplate
{
    /**
     * @param array<string, string> $values mark => plain text
     * @return string path of the filled document, a temporary file the caller sends and deletes
     */
    public function filledWith(array $values): string;

    public function extension(): string;

    public function contentType(): string;
}
