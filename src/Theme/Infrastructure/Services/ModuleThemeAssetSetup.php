<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Pollora\Modules\Infrastructure\Services\ModuleAssetManager;
use Pollora\Theme\Domain\Contracts\ThemeAssetSetupInterface;

/**
 * Theme assets handled by the module asset manager shared with plugins.
 */
final readonly class ModuleThemeAssetSetup implements ThemeAssetSetupInterface
{
    public function __construct(private ModuleAssetManager $assets) {}

    public function setup(string $themeName, string $themePath): void
    {
        // A theme always uses 'theme' as container name
        $this->assets->setupModuleAssets($themeName, $themePath, 'theme');
        $this->assets->loadModuleIncludes($themePath);
        $this->assets->registerModuleBladeDirectives($themePath);
    }

    public function registerViewPaths(string $themeName, string $themePath): void
    {
        $this->assets->registerModuleViewPaths($themePath, 'theme', $themeName);
    }
}
