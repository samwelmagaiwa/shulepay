<?php

namespace Tests;

use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Settings remembered by one test must not leak into the next.
        PrivateFiles::flushSettings();
    }
}
