<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Contracts;

/**
 * Assets, views, includes and Blade directives of a module (theme, plugin, etc.).
 */
interface ModuleAssetManagerInterface
{
    /**
     * Add the asset container and the view paths of a module.
     */
    public function setupModuleAssets(string $moduleName, string $modulePath, string $moduleType, ?string $moduleSlug = null): void;

    /**
     * Add the asset container of a module, and nothing else.
     *
     * @return string|null The container name, or null when there is no asset manager
     */
    public function setupModuleAssetContainer(string $moduleName, string $modulePath, string $moduleType, ?string $moduleSlug = null): ?string;

    /**
     * Root directory of every module whose assets were set up, keyed by asset container name.
     *
     * @return array<string, string>
     */
    public function getModuleRoots(): array;

    /**
     * The asset container name and paths a module gets, whether or not it has been set up yet.
     *
     * @return array{container: string, hot_file: string, build_directory: string, manifest_path: string}
     */
    public function expectedAssetConfiguration(string $moduleName, string $moduleType, ?string $moduleSlug = null): array;

    /**
     * Load the include files of a module.
     */
    public function loadModuleIncludes(string $modulePath): void;

    /**
     * Register the Blade directives a module declares.
     */
    public function registerModuleBladeDirectives(string $modulePath): void;

    /**
     * Register the view paths of a module.
     */
    public function registerModuleViewPaths(string $modulePath, string $moduleType, ?string $moduleSlug = null): void;
}
