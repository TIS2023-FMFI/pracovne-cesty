<?php

namespace Tests\Feature\Auth;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\DatabaseTestCase;

/**
 * Forms that anybody can submit without signing in accept only a few submissions a minute
 * from one address, so they cannot be used to flood mailboxes or to guess tokens.
 */
class PublicFormThrottleTest extends DatabaseTestCase
{
    private const SUBMISSIONS_PER_MINUTE = 10;

    public static function publicForms(): array
    {
        return [
            'forgotten password' => ['password.email'],
            'new password' => ['password.update'],
            'registration' => ['user.register-submit'],
        ];
    }

    #[DataProvider('publicForms')]
    public function test_submissions_over_the_limit_are_turned_away(string $routeName): void
    {
        for ($i = 0; $i < self::SUBMISSIONS_PER_MINUTE; $i++) {
            $this->assertNotThrottled($this->post(route($routeName), []));
        }

        $this->post(route($routeName), [])->assertTooManyRequests();
    }

    #[DataProvider('publicForms')]
    public function test_submissions_are_accepted_again_after_a_minute(string $routeName): void
    {
        for ($i = 0; $i <= self::SUBMISSIONS_PER_MINUTE; $i++) {
            $this->post(route($routeName), []);
        }

        $this->travel(61)->seconds();

        $this->assertNotThrottled($this->post(route($routeName), []));
    }

    public function test_visitors_behind_the_proxy_on_the_same_server_are_told_apart(): void
    {
        for ($i = 0; $i < self::SUBMISSIONS_PER_MINUTE; $i++) {
            $this->viaTheProxyFrom('198.51.100.1')->post(route('password.email'), []);
        }

        $this->assertNotThrottled($this->viaTheProxyFrom('198.51.100.2')->post(route('password.email'), []));
    }

    public function test_visitors_are_told_apart_also_when_the_proxy_connects_over_ipv6(): void
    {
        for ($i = 0; $i < self::SUBMISSIONS_PER_MINUTE; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '::1'])->withHeader('X-Forwarded-For', '198.51.100.1')
                ->post(route('password.email'), []);
        }

        $this->assertNotThrottled(
            $this->withServerVariables(['REMOTE_ADDR' => '::1'])->withHeader('X-Forwarded-For', '198.51.100.2')
                ->post(route('password.email'), [])
        );
    }

    public function test_a_visitor_coming_round_the_proxy_cannot_pick_their_address(): void
    {
        for ($i = 0; $i < self::SUBMISSIONS_PER_MINUTE; $i++) {
            $this->directlyFrom('203.0.113.9', claimingToBe: "198.51.100.{$i}")->post(route('password.email'), []);
        }

        $this->directlyFrom('203.0.113.9', claimingToBe: '198.51.100.99')
            ->post(route('password.email'), [])
            ->assertTooManyRequests();
    }

    /** The public address /cesty is Apache on the same machine, forwarding to the application on localhost. */
    private function viaTheProxyFrom(string $visitor): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-For', $visitor);
    }

    /** The application's own port is reachable from outside too (question O43). */
    private function directlyFrom(string $address, string $claimingToBe): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->withHeader('X-Forwarded-For', $claimingToBe);
    }

    private function assertNotThrottled(TestResponse $response): void
    {
        $this->assertNotSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
    }
}
