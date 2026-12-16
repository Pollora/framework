<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Contracts;

/**
 * Route files of a module.
 */
interface ModuleRouteLoaderInterface
{
    /**
     * Load every route file of a module.
     */
    public function loadModuleRoutes(ModuleInterface $module): void;
}
