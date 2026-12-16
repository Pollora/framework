<?php

declare(strict_types=1);

use Illuminate\Contracts\Translation\Loader;
use Pollora\Application\Application\Services\ConsoleDetectionService;
use Pollora\Collection\Domain\Contracts\CollectionFactoryInterface;
use Pollora\Collection\Infrastructure\Providers\CollectionServiceProvider;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Hook\Domain\Contract\Filter;
use Pollora\Modules\Domain\Contracts\ModuleRepositoryInterface;
use Pollora\Plugin\Infrastructure\Providers\PluginServiceProvider;
use Pollora\Theme\Domain\Contracts\ThemeRegistrarInterface;
use Pollora\Theme\Domain\Contracts\ThemeService;
use Pollora\Theme\Domain\Support\ThemeCollection;
use Pollora\Theme\Domain\Support\ThemeConfig;
use Pollora\Theme\Infrastructure\Providers\ThemeServiceProvider;

/**
 * The theme repository keeps what it found. With the bindings the provider really
 * makes, registering or resetting a theme must make it look again.
 */
beforeEach(function (): void {
    $this->themePath = sys_get_temp_dir().'/pollora-cache-'.uniqid().'/my-theme';
    mkdir($this->themePath, 0755, true);
    file_put_contents($this->themePath.'/style.css', "/*\nTheme Name: My Theme\n*/\n");

    Brain\Monkey\Functions\when('get_stylesheet')->justReturn('my-theme');
    Brain\Monkey\Functions\when('get_stylesheet_directory')->justReturn($this->themePath);

    $this->app->instance(Filter::class, Mockery::mock(Filter::class)->shouldIgnoreMissing());
    $this->app->instance(Action::class, Mockery::mock(Action::class)->shouldIgnoreMissing());

    if (! $this->app->bound(CollectionFactoryInterface::class)) {
        $this->app->register(CollectionServiceProvider::class);
    }

    $console = Mockery::mock(ConsoleDetectionService::class)->shouldIgnoreMissing();
    $console->shouldReceive('isConsole')->andReturnTrue();
    $this->app->instance(ConsoleDetectionService::class, $console);

    $this->app->instance('translator', new class
    {
        public function getLoader(): Loader
        {
            return Mockery::mock(Loader::class)->shouldIgnoreMissing();
        }
    });

    $this->app->register(ThemeServiceProvider::class);
});

afterEach(function (): void {
    ThemeConfig::reset();
    (new ReflectionProperty(ThemeCollection::class, 'collectionFactory'))->setValue(null, null);
    unlink($this->themePath.'/style.css');
    rmdir($this->themePath);
    rmdir(dirname($this->themePath));
});

it('sees a theme registered after the repository was first read', function (): void {
    $themes = $this->app->make(ThemeService::class);

    expect($themes->hasTheme('my-theme'))->toBeFalse();

    $this->app->make(ThemeRegistrarInterface::class)->register();

    expect($themes->hasTheme('my-theme'))->toBeTrue();
});

it('forgets the theme once the active theme is reset', function (): void {
    $themes = $this->app->make(ThemeService::class);
    $registrar = $this->app->make(ThemeRegistrarInterface::class);
    $registrar->register();

    expect($themes->hasTheme('my-theme'))->toBeTrue();

    $registrar->resetActiveTheme();

    expect($themes->hasTheme('my-theme'))->toBeFalse();
});

it('does not need the module repository contract, which no provider binds', function (): void {
    $this->app->register(PluginServiceProvider::class);

    expect($this->app->bound(ModuleRepositoryInterface::class))->toBeFalse()
        ->and($this->app->bound('theme.repository'))->toBeTrue();
});
