<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use RuntimeException;
use ZipArchive;

/**
 * The text of a downloaded Word document (body and headers), whitespace collapsed, for assertions.
 */
final class DocxText
{
    public static function of(TestResponse $response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The download is not a Word document.');
        }

        $xml = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^word/(document|header\d*)\.xml$#', $name) === 1) {
                $xml .= ' '.$zip->getFromIndex($i);
            }
        }
        $zip->close();
        @unlink($path);

        $text = html_entity_decode(strip_tags(preg_replace('#</w:p>|<w:tab/>#', ' ', $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
