<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Contracts;

/**
 * Makes the files a theme ships (assets, views, includes, Blade directives) available to the application.
 */
interface ThemeAssetSetupInterface
{
    /**
     * Set up the assets of the theme, load its include files and register its Blade directives.
     */
    public function setup(string $themeName, string $themePath): void;

    /**
     * Put the view paths of the theme ahead of the others.
     */
    public function registerViewPaths(string $themeName, string $themePath): void;
}
