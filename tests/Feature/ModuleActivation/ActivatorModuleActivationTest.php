<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Pollora\Modules\Domain\Contracts\ModuleStateConnector;
use Pollora\Modules\Infrastructure\Activation\ActivatorModuleActivation;
use Pollora\Modules\Infrastructure\Activation\ConnectorActivator;
use Pollora\Modules\Infrastructure\Activation\JsonStateConnector;

describe('ActivatorModuleActivation', function (): void {
    it('reads the connector and the locks of the connector activator', function (): void {
        $connector = Mockery::mock(ModuleStateConnector::class);
        $activator = Mockery::mock(ConnectorActivator::class);
        $activator->shouldReceive('connector')->andReturn($connector);
        $activator->shouldReceive('locks')->andReturn(['Shop' => true]);

        $container = new Container;
        $container->instance(ActivatorInterface::class, $activator);

        $activation = new ActivatorModuleActivation($container, new Repository);

        expect($activation->connector())->toBe($connector)
            ->and($activation->locks())->toBe(['Shop' => true]);
    });

    it('falls back to the statuses file nwidart is configured with, without locks', function (bool $bound): void {
        $file = tempnam(sys_get_temp_dir(), 'statuses');
        file_put_contents($file, '{"Shop": true}');

        $container = new Container;

        if ($bound) {
            $container->instance(ActivatorInterface::class, Mockery::mock(ActivatorInterface::class));
        }

        $activation = new ActivatorModuleActivation($container, new Repository(['modules' => ['activators' => ['file' => ['statuses-file' => $file]]]]));

        expect($activation->connector())->toBeInstanceOf(JsonStateConnector::class)
            ->and($activation->connector()->all())->toBe(['Shop' => true])
            ->and($activation->locks())->toBe([]);

        unlink($file);
    })->with(['another activator' => true, 'no activator' => false]);

    it('reads modules_statuses.json at the project root when nothing is configured', function (): void {
        $directory = sys_get_temp_dir().'/pollora-activation-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.'/modules_statuses.json', '{"Blog": false}');
        $this->app->setBasePath($directory);

        $activation = new ActivatorModuleActivation(new Container, new Repository);

        expect($activation->connector()->all())->toBe(['Blog' => false]);

        unlink($directory.'/modules_statuses.json');
        rmdir($directory);
    });
});
