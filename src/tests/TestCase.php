<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // The test client asks for English by itself; the texts are tested in Slovak
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => 'sk']);
    }

    /** Another person in the same test is another visit: the session must not hold the password of the one before. */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? $this->app['auth']->getDefaultDriver()));

        return parent::be($user, $guard);
    }
}
