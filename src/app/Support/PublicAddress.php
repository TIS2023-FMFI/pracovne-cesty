<?php

namespace App\Support;

/**
 * Turns an address the application built for itself into the public one, for e-mails and for JavaScript.
 *
 * On production the application runs at http://localhost:8097 behind the main Apache, which rewrites that
 * address into https://kempelen…/cesty only in the links and forms of a page (mod_proxy_html), never in e-mails,
 * data-* attributes or JSON. Without a public address configured (development, tests) the address stays as it is.
 */
final class PublicAddress
{
    public static function of(string $url): string
    {
        $publicRoot = config('cesty.public_url');
        $ownRoot = rtrim(url('/'), '/');
        if (blank($publicRoot) || ! str_starts_with($url, $ownRoot)) {
            return $url;
        }

        // The application's own root: http://localhost:8097 in a request, APP_URL in the scheduler
        return rtrim($publicRoot, '/').substr($url, strlen($ownRoot));
    }
}
