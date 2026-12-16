<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Contracts;

/**
 * Configuration files of a module (theme, plugin, etc.).
 */
interface ModuleConfigurationLoaderInterface
{
    /**
     * Load every configuration file of a module's config directory.
     */
    public function loadModuleConfiguration(string $modulePath, string $moduleType): void;

    /**
     * Get a configuration value of a module type.
     */
    public function getModuleConfig(string $moduleType, string $key, mixed $default = null): mixed;

    /**
     * Set a configuration value of a module type.
     */
    public function setModuleConfig(string $moduleType, string $key, mixed $value): void;

    /**
     * Whether a configuration value exists for a module type.
     */
    public function hasModuleConfig(string $moduleType, string $key): bool;
}
