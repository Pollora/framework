<?php

declare(strict_types=1);

namespace Pollora\Plugin\Infrastructure\Models;

use Illuminate\Container\Container;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Application;
use Illuminate\Support\Env;
use Illuminate\Support\Str;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Plugin\Domain\Models\PluginModule;
use Pollora\Plugin\Infrastructure\Services\PluginAutoloader;
use Pollora\Support\Domain\Value;

/**
 * Laravel-specific plugin module implementation.
 *
 * Extends the base PluginModule to provide Laravel-specific functionality
 * including service provider registration, autoloading, configuration management,
 * and dependency injection integration.
 */
class LaravelPluginModule extends PluginModule
{
    /**
     * Configurations that are delayed until WordPress is ready for translations.
     *
     * @var array<mixed>
     */
    protected array $delayedConfigs = [];

    /**
     * Create a new LaravelPluginModule instance.
     *
     * @param  string  $name  Plugin name
     * @param  string  $path  Plugin path
     * @param  Container  $app  Laravel container (Application in runtime)
     */
    public function __construct(
        string $name,
        string $path,
        protected Container $app
    ) {
        parent::__construct($name, $path);
    }

    /**
     * Get the cached services path for this plugin.
     *
     * @return string Cached services path
     */
    public function getCachedServicesPath(): string
    {
        // Check if we are running on a Laravel Vapor managed instance
        if (! is_null(config('vapor.maintenance_mode', Env::get('VAPOR_MAINTENANCE_MODE')))) {
            return Str::replaceLast('config.php', $this->getSnakeName().'_plugin.php', $this->cachePath(vapor: true));
        }

        return Str::replaceLast('services.php', $this->getSnakeName().'_plugin.php', $this->cachePath(vapor: false));
    }

    /**
     * Where the application caches its configuration ($vapor) or its services
     * manifest. Only the application knows: any container that answers
     * getCachedConfigPath() and getCachedServicesPath() as it does is accepted.
     *
     * @throws \LogicException When the plugin was built with a container that does not know
     */
    private function cachePath(bool $vapor): string
    {
        $app = $this->app;

        if (! method_exists($app, 'getCachedConfigPath') || ! method_exists($app, 'getCachedServicesPath')) {
            throw new \LogicException(sprintf('The cached services path of the %s "%s" needs the Laravel application, %s given.', 'plugin', $this->getName(), $app::class));
        }

        return Value::string($vapor ? $app->getCachedConfigPath() : $app->getCachedServicesPath());
    }

    /**
     * Register the plugin's service providers.
     */
    public function register(): void
    {
        $this->registerAliases();
        $this->registerFiles();
        $this->registerTranslations();
        $this->registerConfig();

        parent::register();
    }

    /**
     * Register plugin autoloading using fixed namespace convention.
     */
    public function registerAutoloading(): void
    {
        if ($this->app->bound(PluginAutoloader::class)) {
            $autoloader = $this->app->make(PluginAutoloader::class);
            $autoloader->registerPluginModule($this);
        }
    }

    /**
     * Register plugin aliases.
     */
    protected function registerAliases(): void
    {
        // Skip alias registration if AliasLoader is not available (e.g., in tests)
        if (! class_exists(AliasLoader::class)) {
            return;
        }

        $loader = AliasLoader::getInstance();
        $aliases = $this->getAliases();

        foreach ($aliases as $aliasName => $aliasClass) {
            $loader->alias($aliasName, $aliasClass);
        }
    }

    /**
     * Register plugin files.
     */
    protected function registerFiles(): void
    {
        $files = $this->getFiles();

        foreach ($files as $file) {
            $filePath = $this->getPath().'/'.$file;
            if (file_exists($filePath)) {
                require_once $filePath;
            }
        }
    }

    /**
     * Register plugin translations.
     */
    protected function registerTranslations(): void
    {
        $langPath = $this->getPath().'/languages';

        if (is_dir($langPath) && $this->app->bound('translator')) {
            $this->app['translator']->addNamespace($this->getLowerName(), $langPath);
        }
    }

    /**
     * Register plugin configuration.
     */
    protected function registerConfig(): void
    {
        $configPath = $this->getPath().'/config';

        if (! is_dir($configPath)) {
            return;
        }

        $configFiles = glob($configPath.'/*.php') ?: [];
        $translationDependentConfigs = ['admin-menu.php', 'settings.php'];

        foreach ($configFiles as $configFile) {
            $configName = basename($configFile, '.php');
            $key = 'plugin.'.$configName;
            $fileName = basename($configFile);

            if (in_array($fileName, $translationDependentConfigs, true)) {
                $this->loadDeferredConfiguration($configFile, $key);
            } elseif (file_exists($configFile)) {
                $this->app['config']->set($key, require $configFile);
            }
        }
    }

    /**
     * Defer loading of a config file until WordPress translations are available.
     *
     * Some config files (admin-menu.php, settings.php) use translation functions
     * like __() which require WordPress to be fully initialized. These configs
     * are loaded on the 'init' hook to ensure translations work correctly.
     */
    protected function loadDeferredConfiguration(string $configFile, string $key): void
    {
        if ($this->app->bound(Action::class)) {
            $this->app->make(Action::class)->add('init', function () use ($configFile, $key): void {
                if (file_exists($configFile)) {
                    $this->app['config']->set($key, require $configFile);
                }
            });
        } else {
            $this->delayedConfigs[$key] = $configFile;
        }
    }

    /**
     * Get plugin service providers.
     *
     * @return array<int, string> Service providers array
     */
    public function getProviders(): array
    {
        return Value::stringList($this->get('providers', []));
    }

    /**
     * Get plugin aliases.
     *
     * @return array<string, string> Aliases array
     */
    public function getAliases(): array
    {
        return Value::stringMap($this->get('aliases', []));
    }

    /**
     * Get plugin files to load.
     *
     * @return array<int, string> Files array
     */
    public function getFiles(): array
    {
        return Value::stringList($this->get('files', []));
    }

    /**
     * Get plugin routes directory.
     *
     * @return string Plugin routes directory path
     */
    public function getRoutesPath(): string
    {
        return $this->getPath().'/routes';
    }

    /**
     * Get plugin views directory.
     *
     * @return string Plugin views directory path
     */
    public function getViewsPath(): string
    {
        return $this->getPath().'/views';
    }

    /**
     * Get plugin config directory.
     *
     * @return string Plugin config directory path
     */
    public function getConfigPath(): string
    {
        return $this->getPath().'/config';
    }

    /**
     * Get plugin migrations directory.
     *
     * @return string Plugin migrations directory path
     */
    public function getMigrationsPath(): string
    {
        return $this->getPath().'/database/migrations';
    }

    /**
     * Get plugin factories directory.
     *
     * @return string Plugin factories directory path
     */
    public function getFactoriesPath(): string
    {
        return $this->getPath().'/database/factories';
    }

    /**
     * Get plugin seeders directory.
     *
     * @return string Plugin seeders directory path
     */
    public function getSeedersPath(): string
    {
        return $this->getPath().'/database/seeders';
    }

    /**
     * Get plugin assets directory.
     *
     * @return string Plugin assets directory path
     */
    public function getAssetsPath(): string
    {
        return $this->getPath().'/assets';
    }

    /**
     * Check if plugin has migrations.
     *
     * @return bool True if plugin has migrations
     */
    public function hasMigrations(): bool
    {
        $migrationsPath = $this->getMigrationsPath();

        return is_dir($migrationsPath) && (glob($migrationsPath.'/*.php') ?: []) !== [];
    }

    /**
     * Check if plugin has routes.
     *
     * @return bool True if plugin has routes
     */
    public function hasRoutes(): bool
    {
        $routesPath = $this->getRoutesPath();

        return is_dir($routesPath) && (
            file_exists($routesPath.'/web.php') ||
            file_exists($routesPath.'/api.php') ||
            file_exists($routesPath.'/admin.php')
        );
    }

    /**
     * Check if plugin has views.
     *
     * @return bool True if plugin has views
     */
    public function hasViews(): bool
    {
        return is_dir($this->getViewsPath());
    }

    /**
     * Get extra path for plugin directory structure.
     *
     * @param  string  $path  Path to append
     * @return string Full path
     */
    public function getExtraPath(string $path): string
    {
        return $this->getPath().($path !== '' && $path !== '0' ? '/'.trim($path, '/') : '');
    }

    /**
     * Get plugin admin directory.
     *
     * @return string Plugin admin directory path
     */
    public function getAdminPath(): string
    {
        return $this->getPath().'/admin';
    }

    /**
     * Get plugin public directory.
     *
     * @return string Plugin public directory path
     */
    public function getPublicPath(): string
    {
        return $this->getPath().'/public';
    }

    /**
     * Get plugin includes directory.
     *
     * @return string Plugin includes directory path
     */
    public function getIncludesPath(): string
    {
        return $this->getPath().'/includes';
    }

    /**
     * Check if plugin has admin functionality.
     *
     * @return bool True if plugin has admin functionality
     */
    public function hasAdmin(): bool
    {
        return is_dir($this->getAdminPath());
    }

    /**
     * Check if plugin has public functionality.
     *
     * @return bool True if plugin has public functionality
     */
    public function hasPublic(): bool
    {
        return is_dir($this->getPublicPath());
    }
}
