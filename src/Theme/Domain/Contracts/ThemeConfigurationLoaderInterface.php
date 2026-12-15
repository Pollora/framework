<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Contracts;

/**
 * Loads the configuration files of a theme.
 */
interface ThemeConfigurationLoaderInterface
{
    public function load(string $themePath): void;
}
