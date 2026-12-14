<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a downloaded file whose type mentions xml (Word, Excel, an XML receipt) as plain bytes.
 *
 * The main Apache that proxies /cesty/ rewrites links in pages with mod_proxy_html, and its mod_xml2enc
 * re-encodes every response whose type contains "xml" as if it were Latin-1 text, which corrupts these files.
 * The file name keeps its extension, so the browser and Office still open them.
 */
class ProxySafeDownloads
{
    private const PLAIN_BYTES = 'application/octet-stream';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (self::isDownload($response) && self::mentionsXml($response)) {
            $response->headers->set('Content-Type', self::PLAIN_BYTES);
        }

        return $response;
    }

    private static function isDownload(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Disposition'), 'attachment');
    }

    private static function mentionsXml(Response $response): bool
    {
        return str_contains(strtolower((string) $response->headers->get('Content-Type')), 'xml');
    }
}
