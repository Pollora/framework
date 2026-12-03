<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Pollora\Testing\IsolatesWordPressHooks;

abstract class IsolatedModuleLoadingTestCase extends ModuleLoadingTestCase
{
    use IsolatesWordPressHooks;
}
