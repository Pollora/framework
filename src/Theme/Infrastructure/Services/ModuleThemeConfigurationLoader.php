<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Pollora\Modules\Infrastructure\Services\ModuleConfigurationLoader;
use Pollora\Theme\Domain\Contracts\ThemeConfigurationLoaderInterface;

/**
 * Theme configuration read by the module configuration loader shared with plugins.
 */
final readonly class ModuleThemeConfigurationLoader implements ThemeConfigurationLoaderInterface
{
    public function __construct(private ModuleConfigurationLoader $loader) {}

    public function load(string $themePath): void
    {
        $this->loader->loadModuleConfiguration($themePath, 'theme');
    }
}
