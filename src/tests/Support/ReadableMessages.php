<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * A validation message is read by a traveller or the secretariat, not by a programmer: no field names like
 * "event url", "files.0" or "settings.vat rate" may leak into it (QA 13. 12.).
 */
final class ReadableMessages
{
    private const TECHNICAL = '/[a-z]+_[a-z]+|\.\d|\b(staff|settings|files|url|id|sofia|institution|event)\b/';

    /** @param iterable<string> $messages */
    public static function assertAll(iterable $messages): void
    {
        foreach ($messages as $message) {
            Assert::assertDoesNotMatchRegularExpression(self::TECHNICAL, $message, "Technical name in: $message");
        }
    }
}
