<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Orchestra\Testbench\TestCase;
use Pollora\Testing\IsolatesWordPressHooks;

abstract class IsolatedTestCase extends TestCase
{
    use BootsNextApplication;
    use IsolatesWordPressHooks;

    protected function getPackageProviders($app): array
    {
        return [HookingServiceProvider::class];
    }
}
