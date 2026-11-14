<?php

namespace Tests\Feature\Foundation;

use Tests\TestCase;

/**
 * What production gets when its .env does not say otherwise (task 1.4.6).
 *
 * The configuration files are read afresh with the setting removed from the environment,
 * so the local .env of whoever runs the tests does not matter.
 */
class ProductionSettingsTest extends TestCase
{
    public function test_the_session_cookie_has_a_name_of_its_own_on_the_shared_server(): void
    {
        $this->assertSame('cesty_dai', $this->defaultOf('session', 'cookie', 'SESSION_COOKIE'));
    }

    public function test_a_session_lasts_a_working_day_so_a_long_form_is_not_lost(): void
    {
        $this->assertSame(8 * 60, $this->defaultOf('session', 'lifetime', 'SESSION_LIFETIME'));
    }

    public function test_only_the_proxy_on_the_same_machine_is_believed(): void
    {
        // Apache reaches http://localhost:8097 over IPv4 or IPv6, depending on how localhost resolves.
        $this->assertSame(['127.0.0.1', '::1'], $this->defaultOf('cesty', 'trusted_proxies', 'CESTY_TRUSTED_PROXIES'));
    }

    public function test_listed_proxies_may_have_spaces_and_a_stray_comma(): void
    {
        putenv('CESTY_TRUSTED_PROXIES= 10.0.0.1 ,10.0.1.0/24,');
        try {
            $proxies = (require config_path('cesty.php'))['trusted_proxies'];
        } finally {
            putenv('CESTY_TRUSTED_PROXIES');
        }

        $this->assertSame(['10.0.0.1', '10.0.1.0/24'], $proxies);
    }

    public function test_the_error_log_is_a_file_a_day_kept_for_two_weeks(): void
    {
        $logging = $this->configWithout('logging', 'LOG_CHANNEL');

        $this->assertSame(['daily'], $logging['channels'][$logging['default']]['channels']);
        $this->assertSame(14, $logging['channels']['daily']['days']);
    }

    public function test_a_new_log_file_can_be_written_by_both_the_web_server_and_cron(): void
    {
        // On production the web server (webcesty) and cron (cesty) share the group webcesty.
        $this->assertSame(0664, $this->configWithout('logging', 'LOG_CHANNEL')['channels']['daily']['permission']);
    }

    private function defaultOf(string $file, string $key, string $variable): mixed
    {
        return $this->configWithout($file, $variable)[$key];
    }

    private function configWithout(string $file, string $variable): array
    {
        $saved = [getenv($variable), $_ENV[$variable] ?? null, $_SERVER[$variable] ?? null];
        putenv($variable);
        unset($_ENV[$variable], $_SERVER[$variable]);
        try {
            return require config_path("{$file}.php");
        } finally {
            if ($saved[0] !== false) {
                putenv("{$variable}={$saved[0]}");
            }
            if ($saved[1] !== null) {
                $_ENV[$variable] = $saved[1];
            }
            if ($saved[2] !== null) {
                $_SERVER[$variable] = $saved[2];
            }
        }
    }
}
