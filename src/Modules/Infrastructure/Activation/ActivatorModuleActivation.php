<?php

declare(strict_types=1);

namespace Pollora\Modules\Infrastructure\Activation;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Pollora\Modules\Domain\Contracts\ModuleActivationInterface;
use Pollora\Modules\Domain\Contracts\ModuleStateConnector;
use Pollora\Support\Domain\Value;

/**
 * The activation state as the bound nwidart activator sees it.
 */
class ActivatorModuleActivation implements ModuleActivationInterface
{
    public function __construct(
        private readonly Container $app,
        private readonly Repository $config,
    ) {}

    public function connector(): ModuleStateConnector
    {
        $activator = $this->activator();

        if ($activator instanceof ConnectorActivator) {
            return $activator->connector();
        }

        return new JsonStateConnector(Value::string($this->config->get('modules.activators.file.statuses-file', base_path('modules_statuses.json'))));
    }

    public function locks(): array
    {
        $activator = $this->activator();

        return $activator instanceof ConnectorActivator ? $activator->locks() : [];
    }

    private function activator(): ?ActivatorInterface
    {
        return $this->app->bound(ActivatorInterface::class) ? $this->app->make(ActivatorInterface::class) : null;
    }
}
