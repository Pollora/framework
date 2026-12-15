<?php

declare(strict_types=1);

namespace Pollora\Modules\Infrastructure\Services;

use Illuminate\Container\Container;
use Nwidart\Modules\Contracts\RepositoryInterface;
use Nwidart\Modules\Module;
use Pollora\Discovery\Application\Services\DiscoveryManager;
use Pollora\Discovery\Domain\Contracts\DiscoveryEngineInterface;
use Pollora\Discovery\Domain\Models\DirectoryLocation;
use Pollora\Modules\Domain\Contracts\ModuleDiscoveryInterface;
use Psr\Log\LoggerInterface;

/**
 * Laravel Module Discovery Service
 *
 * This service handles discovery for Laravel Modules created with nwidart/laravel-modules.
 * It integrates with the Module facade to find enabled modules and run discovery on them.
 */
class LaravelModuleDiscovery implements ModuleDiscoveryInterface
{
    /** @var array<string, array{module: Module, engine: DiscoveryEngineInterface, path: string}> */
    protected array $discoveredModules = [];

    private ?LoggerInterface $logger = null;

    public function __construct(
        protected Container $container
    ) {
        try {
            $this->logger = $container->make(LoggerInterface::class);
        } catch (\Throwable) {
        }
    }

    /**
     * Discover all enabled Laravel modules and store them for later application.
     */
    public function discoverLaravelModules(): void
    {
        if (! $this->isLaravelModulesAvailable()) {
            return;
        }

        try {
            $enabledModules = $this->getEnabledModules();

            foreach ($enabledModules as $module) {
                $this->discoverModuleOnly($module);
            }
        } catch (\Throwable $throwable) {
            $this->logger?->error('Laravel Module discovery error', ['exception' => $throwable]);
        }
    }

    /**
     * Apply all discovered Laravel modules.
     */
    public function applyLaravelModules(): void
    {
        if ($this->discoveredModules === []) {
            return;
        }

        try {
            foreach ($this->discoveredModules as $engineData) {
                $engineData['engine']->apply();
            }
        } catch (\Throwable $throwable) {
            $this->logger?->error('Laravel Module apply error', ['exception' => $throwable]);
        }
    }

    /**
     * Discover a specific Laravel module by name.
     */
    public function discoverLaravelModule(string $moduleName): void
    {
        if (! $this->isLaravelModulesAvailable()) {
            return;
        }

        try {
            $module = $this->findModule($moduleName);
            if ($module instanceof Module && $module->isEnabled()) {
                $this->discoverModule($module);
            }
        } catch (\Throwable $throwable) {
            $this->logger?->error(sprintf('Laravel Module discovery error for %s', $moduleName), ['exception' => $throwable]);
        }
    }

    /**
     * Get all enabled Laravel modules and their discovery data.
     *
     * @return array<string, array<string, mixed>>
     */
    public function discoverAndReturnLaravelModules(): array
    {
        if (! $this->isLaravelModulesAvailable()) {
            return [];
        }

        $results = [];

        try {
            $enabledModules = $this->getEnabledModules();

            foreach ($enabledModules as $module) {
                $moduleResults = $this->discoverAndReturnModule($module);
                if ($moduleResults !== []) {
                    $results[$module->getName()] = $moduleResults;
                }
            }
        } catch (\Throwable $throwable) {
            $this->logger?->error('Laravel Module discovery error', ['exception' => $throwable]);
        }

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function discover(string $path): void
    {
        // This method is required by the interface but not used for Laravel modules
        // Laravel modules are discovered by their module structure, not by path
    }

    /**
     * {@inheritDoc}
     */
    public function discoverAndReturn(string $path): array
    {
        // This method is required by the interface but not used for Laravel modules
        // Laravel modules are discovered by their module structure, not by path
        return [];
    }

    /**
     * Check if Laravel Modules package is available.
     */
    protected function isLaravelModulesAvailable(): bool
    {
        return interface_exists(RepositoryInterface::class) &&
               $this->container->bound('modules');
    }

    /**
     * Get all enabled Laravel modules.
     *
     * @return array<Module>
     */
    protected function getEnabledModules(): array
    {
        try {
            /** @var RepositoryInterface $repository */
            $repository = $this->container->make('modules');

            return $repository->allEnabled();
        } catch (\Throwable $throwable) {
            $this->logger?->error('Error getting enabled modules', ['exception' => $throwable]);

            return [];
        }
    }

    /**
     * Find a specific Laravel module by name.
     */
    protected function findModule(string $name): ?Module
    {
        try {
            /** @var RepositoryInterface $repository */
            $repository = $this->container->make('modules');

            return $repository->find($name);
        } catch (\Throwable $throwable) {
            $this->logger?->error(sprintf('Error finding module %s', $name), ['exception' => $throwable]);

            return null;
        }
    }

    /**
     * The directory a module keeps its classes in: `app/`, else `src/`.
     *
     * The same precedence as ModuleAutoloader and the generators
     * (ResolvesSourceDirectory), so that discovery scans the directory the
     * classes are written to and autoloaded from. Null when the module has neither.
     *
     * @param  Module  $module  The nwidart module
     */
    protected function sourcePath($module): ?string
    {
        $root = rtrim((string) $module->getPath(), '/');

        foreach (['/app', '/src'] as $directory) {
            if (is_dir($root.$directory)) {
                return $root.$directory;
            }
        }

        return null;
    }

    /**
     * Run discovery on a specific module without applying.
     *
     * @param  Module  $module  The nwidart module
     */
    protected function discoverModuleOnly($module): void
    {
        $appPath = $this->sourcePath($module);

        if ($appPath === null || ! $this->container->bound(DiscoveryEngineInterface::class)) {
            return;
        }

        try {
            // Create a fresh engine instance for each module to avoid interference
            $engine = $this->container->makeWith(DiscoveryEngineInterface::class, []);

            $location = new DirectoryLocation($appPath);
            $engine->addLocation($location)->discover();

            // Store engine for later application
            $this->discoveredModules[$module->getName()] = [
                'module' => $module,
                'engine' => $engine,
                'path' => $appPath,
            ];
        } catch (\Throwable $throwable) {
            $this->logger?->error(sprintf('Discovery error for module %s', $module->getName()), ['exception' => $throwable]);
        }
    }

    /**
     * Run discovery on a specific module (legacy method for compatibility).
     *
     * @param  Module  $module  The nwidart module
     */
    protected function discoverModule($module): void
    {
        $this->discoverModuleOnly($module);

        // Apply immediately for backward compatibility
        if (isset($this->discoveredModules[$module->getName()])) {
            $this->discoveredModules[$module->getName()]['engine']->apply();
        }
    }

    /**
     * Run discovery on a specific module and return results.
     *
     * @param  Module  $module  The nwidart module
     * @return array<string, mixed>
     */
    protected function discoverAndReturnModule($module): array
    {
        $appPath = $this->sourcePath($module);

        if ($appPath === null || ! $this->container->bound(DiscoveryManager::class)) {
            return [];
        }

        try {
            /** @var DiscoveryManager $manager */
            $manager = $this->container->make(DiscoveryManager::class);

            $location = new DirectoryLocation($appPath);

            return $manager->discoverAllInLocation($location);
        } catch (\Throwable $throwable) {
            $this->logger?->error(sprintf('Discovery error for module %s', $module->getName()), ['exception' => $throwable]);

            return [];
        }
    }
}
