<?php

declare(strict_types=1);

namespace Pollora\Theme\Application\Services;

use Illuminate\Foundation\Application;
use Pollora\Modules\Domain\Contracts\ModuleDiscoveryOrchestratorInterface;
use Pollora\Modules\Domain\Contracts\ModuleRepositoryInterface;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ResettableThemeCacheInterface;
use Pollora\Theme\Domain\Contracts\ThemeAssetSetupInterface;
use Pollora\Theme\Domain\Contracts\ThemeComponentSetupInterface;
use Pollora\Theme\Domain\Contracts\ThemeConfigurationLoaderInterface;
use Pollora\Theme\Domain\Contracts\ThemeModuleInterface;
use Pollora\Theme\Domain\Contracts\ThemeRegistrarInterface;
use Pollora\Theme\Domain\Contracts\ThemeRouteLoaderInterface;
use Pollora\Theme\Domain\Contracts\ThemeService;
use Pollora\Theme\Infrastructure\Models\LaravelThemeModule;
use Pollora\Theme\Infrastructure\Services\WordPressThemeParser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Simplified theme self-registration service.
 */
class ThemeRegistrar implements ThemeRegistrarInterface
{
    private ?ThemeModuleInterface $activeTheme = null;

    /**
     * @deprecated The WordPressThemeParser type of $themeParser only: in 14.0 the parameter and the property take
     *             Pollora\Theme\Domain\Contracts\ThemeParserInterface, a port added by that release. The class and
     *             its constructor stay.
     */
    public function __construct(
        protected ContainerInterface $app,
        /** @deprecated The type only: Pollora\Theme\Domain\Contracts\ThemeParserInterface in 14.0. The property stays. */
        protected WordPressThemeParser $themeParser
    ) {}

    /**
     * Register a theme as the active theme.
     */
    public function register(): ThemeModuleInterface
    {
        $themeName = get_stylesheet();
        $themePath = get_stylesheet_directory();

        // Parse theme headers if not provided
        $styleCssPath = rtrim((string) $themePath, '/').'/style.css';
        $themeData = $this->themeParser->parseThemeHeaders($styleCssPath); // @phpstan-ignore property.deprecated (only the type of the property changes in 14.0, the framework keeps reading it)

        // Create the theme module
        $theme = $this->createThemeModule($themeName, $themePath); // @phpstan-ignore method.deprecated (only the return type changes in 14.0, the framework keeps calling it)
        $theme->registerAutoloading();
        $theme->setHeaders($themeData);
        $theme->setEnabled(true);

        // Register as the active theme
        $this->activeTheme = $theme;

        // Invalidate repository cache and discover structures
        $this->invalidateRepositoryCache();
        $this->discoverThemeStructures($theme);

        // Load theme configuration
        $this->loadThemeConfiguration($theme);

        // Setup theme components
        $this->setupThemeComponents($theme);

        // Setup theme assets and includes
        $this->setupThemeAssets($theme);

        // Load theme routes (api.php, web.php)
        $this->loadThemeRoutes($theme);

        // Load theme view paths via ThemeManager
        if ($this->app->has(ThemeService::class)) {
            $this->app->get(ThemeService::class)->load($themeName);
        }

        // Register and boot the theme
        $theme->register();
        $theme->boot();

        return $theme;
    }

    /**
     * Create theme module instance.
     *
     * @deprecated The LaravelThemeModule return type only: in 14.0 the method returns
     *             Pollora\Theme\Domain\Contracts\ThemeModuleInterface. The method stays.
     */
    protected function createThemeModule(string $themeName, string $themePath): LaravelThemeModule
    {
        /** @var Application $app */
        $app = $this->app->has('app') ? $this->app->get('app') : $this->app;

        return new LaravelThemeModule($themeName, $themePath, $app);
    }

    /**
     * Invalidate the theme repository cache.
     */
    protected function invalidateRepositoryCache(): void
    {
        // 'theme.repository' is what the provider binds and the theme manager reads;
        // the contract is for a container that binds its own repository under it.
        foreach (['theme.repository', ModuleRepositoryInterface::class] as $binding) {
            if (! $this->app->has($binding)) {
                continue;
            }

            try {
                $repository = $this->app->get($binding);

                if ($repository instanceof ResettableThemeCacheInterface) {
                    $repository->resetCache();
                }
            } catch (\Exception $exception) {
                $this->logError('Failed to invalidate theme repository cache: '.$exception->getMessage());
            }
        }
    }

    /**
     * Perform on-demand discovery for theme structures.
     */
    protected function discoverThemeStructures(ThemeModuleInterface $theme): void
    {
        if (! $this->app->has(ModuleDiscoveryOrchestratorInterface::class)) {
            return;
        }

        try {
            $discoveryService = $this->app->get(ModuleDiscoveryOrchestratorInterface::class);

            // Get the app directory path for the theme
            $appPath = $this->getThemeAppPath($theme);
            if ($appPath && is_dir($appPath)) {
                $discoveryService->discover($appPath);
            }
        } catch (\Exception $exception) {
            $this->logError(sprintf('Theme discovery error for %s: ', $theme->getName()).$exception->getMessage());
        }
    }

    /**
     * Get the app directory path for a theme
     */
    private function getThemeAppPath(ThemeModuleInterface $theme): ?string
    {
        $basePath = $theme->getPath();

        // Check for app/ directory first (preferred)
        $appPath = $basePath.'/app';
        if (is_dir($appPath)) {
            return $appPath;
        }

        // Fallback to src/ directory
        $srcPath = $basePath.'/src';
        if (is_dir($srcPath)) {
            return $srcPath;
        }

        return null;
    }

    /**
     * Process a discovered structure for the theme.
     *
     * @param  mixed  $structure  What the discovery returned for $scoutType
     */
    protected function processDiscoveredStructure($structure, string $scoutType, ThemeModuleInterface $theme): void
    {
        if (! $this->isDebugMode()) {
            return;
        }

        $structureInfo = is_object($structure) && method_exists($structure, 'getFqn')
            ? Value::string($structure->getFqn(), 'unknown')
            : 'unknown';

        $this->logError(sprintf('Discovered %s in theme %s: %s', $scoutType, $theme->getName(), $structureInfo));
    }

    /**
     * Get the currently registered active theme.
     */
    public function getActiveTheme(): ?ThemeModuleInterface
    {
        return $this->activeTheme;
    }

    /**
     * Check if a theme is registered as active.
     */
    public function isThemeActive(string $themeName): bool
    {
        return $this->activeTheme?->getLowerName() === strtolower($themeName);
    }

    /**
     * Reset the active theme registration.
     */
    public function resetActiveTheme(): void
    {
        $this->activeTheme = null;
        $this->invalidateRepositoryCache();
    }

    /**
     * Check if debug mode is enabled.
     */
    protected function isDebugMode(): bool
    {
        return defined('WP_DEBUG') && WP_DEBUG;
    }

    /**
     * Log error message.
     */
    protected function logError(string $message): void
    {
        try {
            $this->app->get(LoggerInterface::class)->error($message);
        } catch (\Throwable) {
        }
    }

    /**
     * Say which step of the registration could not run, instead of leaving it out without a word.
     */
    private function reportUnboundPort(string $port, ThemeModuleInterface $theme, string $consequence): void
    {
        $message = sprintf('Theme %s: %s is not bound, so %s. Register ThemeServiceProvider or bind the port.', $theme->getName(), $port, $consequence);

        if ($this->app->has(LoggerInterface::class)) {
            $this->logError($message);

            return;
        }

        error_log($message);
    }

    /**
     * Load theme-specific configuration.
     */
    protected function loadThemeConfiguration(ThemeModuleInterface $theme): void
    {
        if (! $this->app->has(ThemeConfigurationLoaderInterface::class)) {
            $this->reportUnboundPort(ThemeConfigurationLoaderInterface::class, $theme, 'its configuration was not loaded');

            return;
        }

        try {
            $this->app->get(ThemeConfigurationLoaderInterface::class)->load($theme->getPath());
        } catch (\Exception $exception) {
            $this->logError('Failed to load theme configuration: '.$exception->getMessage());
        }
    }

    /**
     * Setup theme-specific components.
     */
    protected function setupThemeComponents(ThemeModuleInterface $theme): void
    {
        if (! $this->app->has(ThemeComponentSetupInterface::class)) {
            $this->reportUnboundPort(ThemeComponentSetupInterface::class, $theme, 'its components (menus, sidebars, templates, image sizes, supports, patterns) were not set up');

            return;
        }

        try {
            $this->app->get(ThemeComponentSetupInterface::class)->setup('theme.'.$theme->getLowerName());
        } catch (\Exception $exception) {
            $this->logError('Failed to setup theme components: '.$exception->getMessage());
        }
    }

    /**
     * Load theme routes (api.php, web.php).
     */
    protected function loadThemeRoutes(ThemeModuleInterface $theme): void
    {
        if (! $this->app->has(ThemeRouteLoaderInterface::class)) {
            $this->reportUnboundPort(ThemeRouteLoaderInterface::class, $theme, 'its routes were not loaded');

            return;
        }

        try {
            $this->app->get(ThemeRouteLoaderInterface::class)->load($theme);
        } catch (\Exception $exception) {
            $this->logError('Failed to load theme routes: '.$exception->getMessage());
        }
    }

    /**
     * Setup theme assets and includes.
     */
    protected function setupThemeAssets(ThemeModuleInterface $theme): void
    {
        if (! $this->app->has(ThemeAssetSetupInterface::class)) {
            $this->reportUnboundPort(ThemeAssetSetupInterface::class, $theme, 'its assets, include files and Blade directives were not set up');

            return;
        }

        try {
            $this->app->get(ThemeAssetSetupInterface::class)->setup($theme->getLowerName(), $theme->getPath());
        } catch (\Exception $exception) {
            $this->logError('Failed to setup theme assets: '.$exception->getMessage());
        }
    }
}
