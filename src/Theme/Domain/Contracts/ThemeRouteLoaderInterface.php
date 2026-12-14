<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Contracts;

/**
 * Loads the route files of a theme.
 */
interface ThemeRouteLoaderInterface
{
    public function load(ThemeModuleInterface $theme): void;
}
