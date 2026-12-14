<?php

namespace App\Support;

/**
 * Turns an address the application built for itself into the one people open from an e-mail.
 *
 * On production the application runs at http://localhost:8097 behind the main Apache, which rewrites that
 * address into https://kempelen…/cesty only in pages (mod_proxy_html), never in e-mails. Without a public
 * address configured (development, tests) the address stays as it is.
 */
final class PublicAddress
{
    public static function of(string $url): string
    {
        $publicRoot = config('cesty.public_url');
        if (blank($publicRoot)) {
            return $url;
        }

        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $query = parse_url($url, PHP_URL_QUERY);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        return rtrim($publicRoot, '/').$path
            .($query !== null ? '?'.$query : '')
            .($fragment !== null ? '#'.$fragment : '');
    }
}
