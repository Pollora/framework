<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Orchestra\Testbench\TestCase;

abstract class ModuleLoadingTestCase extends TestCase
{
    use BootsNextApplication;

    protected function getPackageProviders($app): array
    {
        return [ModuleLoadingServiceProvider::class];
    }
}
