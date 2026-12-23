<?php

namespace Tests;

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
}
