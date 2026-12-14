<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Contracts;

/**
 * Registers and initializes the components every theme runs (menus, sidebars, templates and the like).
 */
interface ThemeComponentSetupInterface
{
    /**
     * @param  string  $moduleId  The identifier the components are filed under, `theme.{name}`
     */
    public function setup(string $moduleId): void;
}
