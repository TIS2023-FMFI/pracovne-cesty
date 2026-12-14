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

    private function assertNotThrottled(TestResponse $response): void
    {
        $this->assertNotSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
    }
}
