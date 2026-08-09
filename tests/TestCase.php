<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('protected_engine.binary_path', base_path('tests/Fixtures/protected-engine-stub.php'));
        config()->set('protected_engine.timeout', 10);
    }
}
