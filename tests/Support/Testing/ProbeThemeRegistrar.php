<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Illuminate\Contracts\Foundation\Application;
use Pollora\Theme\Domain\Contracts\ThemeModuleInterface;
use Pollora\Theme\Domain\Contracts\ThemeRegistrarInterface;

/**
 * Registers a theme the way Pollora does: little at once, the rest on the actions WordPress fires while it loads.
 */
final readonly class ProbeThemeRegistrar implements ThemeRegistrarInterface
{
    public function __construct(private Application $app) {}

    public function register(): ThemeModuleInterface
    {
        $app = $this->app;
        $name = 'application '.spl_object_id($app);

        ModuleLoadingServiceProvider::$log[] = 'theme registered';

        hookInto('probe_content', [new ProbeThemeHooks($name), 'filterContent']);

        hookInto('init', static function () use ($app): void {
            ModuleLoadingServiceProvider::$log[] = 'theme init';
            $app->make('config')->set('theme.templates', ['wide']);

            hookInto('init', static fn (): null => null, 50);
            hookInto('wp_loaded', static function (): void {
                ModuleLoadingServiceProvider::$log[] = 'theme wp_loaded';
            });
        }, 20);

        hookInto('widgets_init', static function (): void {
            ModuleLoadingServiceProvider::$log[] = 'theme widgets_init';
        });

        hookInto('after_setup_theme', static function () use ($app): void {
            ModuleLoadingServiceProvider::$log[] = 'theme after_setup_theme';
            $app->make('config')->set('theme.menus', ['primary']);
        }, 1);

        hookInto('rest_api_init', static function (): void {
            ModuleLoadingServiceProvider::$log[] = 'theme rest_api_init';
        });

        return \Mockery::mock(ThemeModuleInterface::class);
    }

    public function getActiveTheme(): ?ThemeModuleInterface
    {
        return null;
    }

    public function isThemeActive(string $themeName): bool
    {
        return false;
    }

    public function resetActiveTheme(): void {}
}
