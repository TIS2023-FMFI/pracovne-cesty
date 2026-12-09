<?php

namespace Tests\Feature\Foundation;

use Tests\TestCase;

/**
 * On production the main Apache on the same machine ends HTTPS and forwards /cesty/ to http://localhost:8097/
 * (main.conf). It rewrites http://localhost:8097/ in redirects and HTML into https://kempelen…/cesty/, so the
 * application must keep building its own addresses from localhost:8097. From the proxy it takes only the
 * visitor's address (task 1.4.7); that visitors are told apart is covered by PublicFormThrottleTest.
 */
class ProxyHeadersTest extends TestCase
{
    private const APPLICATION = 'http://localhost:8097';

    public function test_addresses_stay_on_localhost_so_apache_can_rewrite_them(): void
    {
        $response = $this->viaTheProxy()->get(self::APPLICATION . '/');

        $this->assertStringStartsWith(self::APPLICATION . '/', $response->headers->get('Location'));
    }

    /** What mod_proxy sends; mod_proxy adds X-Forwarded-Host and -Server, a scheme or port header may follow. */
    private function viaTheProxy(): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeaders([
            'X-Forwarded-For' => '198.51.100.7',
            'X-Forwarded-Host' => 'kempelen.dai.fmph.uniba.sk',
            'X-Forwarded-Server' => 'kempelen.dai.fmph.uniba.sk',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '443',
        ]);
    }
}
