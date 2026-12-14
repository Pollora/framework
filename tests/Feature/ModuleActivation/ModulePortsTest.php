<?php

declare(strict_types=1);

use Pollora\Modules\Domain\Contracts\ModuleActivationInterface;
use Pollora\Modules\Domain\Contracts\ModuleAssetManagerInterface;
use Pollora\Modules\Domain\Contracts\ModuleConfigurationLoaderInterface;
use Pollora\Modules\Domain\Contracts\ModuleRouteLoaderInterface;
use Pollora\Modules\Infrastructure\Activation\ActivatorModuleActivation;
use Pollora\Modules\Infrastructure\Providers\ModuleServiceProvider;
use Pollora\Modules\Infrastructure\Services\ModuleAssetManager;
use Pollora\Modules\Infrastructure\Services\ModuleConfigurationLoader;
use Pollora\Modules\Infrastructure\Services\ModuleRouteLoader;

beforeEach(function (): void {
    $this->app->register(ModuleServiceProvider::class);
});

it('binds the module activation port', function (): void {
    expect($this->app->make(ModuleActivationInterface::class))->toBeInstanceOf(ActivatorModuleActivation::class);
});

// A project that rebound the concrete class keeps being used through the port
it('resolves a module service port to whatever the concrete key holds', function (string $port, string $concrete): void {
    $override = Mockery::mock($concrete);
    $this->app->instance($concrete, $override);

    expect($this->app->make($port))->toBe($override);
})->with([
    'assets' => [ModuleAssetManagerInterface::class, ModuleAssetManager::class],
    'configuration' => [ModuleConfigurationLoaderInterface::class, ModuleConfigurationLoader::class],
    'routes' => [ModuleRouteLoaderInterface::class, ModuleRouteLoader::class],
]);
