<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Mockery;
use Pollora\Modules\Domain\Enums\ModuleType;
use Pollora\Plugin\Application\Services\PluginRegistrar;
use Pollora\Plugin\Domain\Contracts\PluginModuleInterface;
use Pollora\Testing\WordPressLoadRecorder;
use Pollora\Theme\Domain\Contracts\ThemeRegistrarInterface;

/**
 * Loads WordPress as Pollora's bootstrap does: the first application of the process includes the files that register a
 * plugin and a theme and fires the actions of the load, a later one includes nothing.
 */
final class ModuleLoadingServiceProvider extends ServiceProvider
{
    private static bool $loaded = false;

    /** @var list<string> */
    public static array $log = [];

    public function register(): void
    {
        self::bindRegistrars($this->app);
    }

    /**
     * Binds registrars that log what they are asked to register.
     */
    public static function bindRegistrars(Application $app): void
    {
        $app->instance(ThemeRegistrarInterface::class, new ProbeThemeRegistrar($app));

        $plugins = Mockery::mock(PluginRegistrar::class);
        $plugins->shouldReceive('register')->andReturnUsing(function (string $name, string $path): PluginModuleInterface {
            self::$log[] = "plugin {$name} registered from {$path}";

            hookInto('plugins_loaded', static function (): void {
                self::$log[] = 'plugin plugins_loaded';
            });

            return Mockery::mock(PluginModuleInterface::class);
        });
        $app->instance(PluginRegistrar::class, $plugins);
    }

    public function boot(): void
    {
        $alreadyLoaded = self::$loaded;

        WordPressLoadRecorder::start();

        if (! $alreadyLoaded) {
            hookInto('init', ModuleLoadingServiceProvider::class.'::coreInit');

            pollora_register(ModuleType::Plugin, 'probe-plugin', '/plugins/probe-plugin');
            // A child theme and its parent both register the theme
            pollora_register(ModuleType::Theme);
            pollora_register(ModuleType::Theme);

            foreach (['plugins_loaded', 'after_setup_theme', 'init', 'widgets_init', 'wp_loaded'] as $action) {
                fireHook($action);
            }

            self::$loaded = true;
        }

        WordPressLoadRecorder::finish($alreadyLoaded);
    }

    public static function coreInit(): void
    {
        self::$log[] = 'core init';
    }

    public static function reset(): void
    {
        self::$loaded = false;
        self::$log = [];
    }
}
