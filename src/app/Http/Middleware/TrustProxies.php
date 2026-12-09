<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies: see config('cesty.trusted_proxies'). Only a request coming from one of them
     * may tell the address of the visitor in X-Forwarded-For.
     */
    protected function proxies(): array
    {
        return config('cesty.trusted_proxies');
    }

    /**
     * Only the visitor's address is taken from the proxy. Host, scheme and port stay localhost:8097:
     * the main Apache rewrites http://localhost:8097/ into https://kempelen…/cesty/ (ProxyPassReverse,
     * mod_proxy_html), which would miss addresses built from its X-Forwarded-Host (task 1.4.7).
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR;
}
