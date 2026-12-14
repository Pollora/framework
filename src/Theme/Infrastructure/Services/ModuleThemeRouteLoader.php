<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Pollora\Modules\Infrastructure\Services\ModuleRouteLoader;
use Pollora\Theme\Domain\Contracts\ThemeModuleInterface;
use Pollora\Theme\Domain\Contracts\ThemeRouteLoaderInterface;

/**
 * Theme routes loaded by the module route loader shared with plugins.
 */
final readonly class ModuleThemeRouteLoader implements ThemeRouteLoaderInterface
{
    public function __construct(private ModuleRouteLoader $loader) {}

    public function load(ThemeModuleInterface $theme): void
    {
        $this->loader->loadModuleRoutes($theme);
    }
}
