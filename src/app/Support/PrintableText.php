<?php

namespace App\Support;

/**
 * Text as it may go into a printed document: characters nobody can see in the form (zero-width spaces,
 * direction marks, byte order marks, soft hyphens, control characters other than line breaks and tabs)
 * are dropped, because pdflatex either fails on them or prints rubbish (#219), and a Word document with
 * such a control character is not valid XML and does not open.
 */
final class PrintableText
{
    /** Unicode format characters, line and paragraph separators, C0/C1 controls except tab, line feed and carriage return. */
    private const INVISIBLE = '/[\p{Cf}\p{Zl}\p{Zp}\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}]/u';

    public static function clean(string $text): string
    {
        return preg_replace(self::INVISIBLE, '', $text) ?? $text;
    }

    /**
     * Cleans every string in the data handed to a document template; other values are left alone.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function cleanAll(array $data): array
    {
        return array_map(
            static fn (mixed $value) => is_string($value) ? self::clean($value) : $value,
            $data
        );
    }
}
