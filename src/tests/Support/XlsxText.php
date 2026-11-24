<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use RuntimeException;
use ZipArchive;

/**
 * The text of a downloaded Excel workbook (its shared strings, where every text cell lives), whitespace
 * collapsed, for assertions.
 */
final class XlsxText
{
    public static function of(TestResponse $response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The download is not an Excel workbook.');
        }
        $xml = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        @unlink($path);

        $text = html_entity_decode(strip_tags(str_replace('</si>', ' ', $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
