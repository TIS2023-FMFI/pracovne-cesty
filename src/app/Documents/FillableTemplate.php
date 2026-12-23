<?php

namespace App\Documents;

/**
 * A document from the secretariat whose ${marks} are filled in: the control sheet in Word, the payment
 * order in Excel.
 */
interface FillableTemplate
{
    /**
     * @param  array<string, string>  $values  mark => plain text
     * @return string path of the filled document, a temporary file the caller sends and deletes
     */
    public function filledWith(array $values): string;

    public function extension(): string;

    public function contentType(): string;
}
