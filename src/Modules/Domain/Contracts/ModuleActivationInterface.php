<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Contracts;

/**
 * Where the module states live, and which of them configuration locks.
 */
interface ModuleActivationInterface
{
    /**
     * The connector holding the states: the activator's, or nwidart's JSON file.
     */
    public function connector(): ModuleStateConnector;

    /**
     * States forced by configuration, by module name.
     *
     * @return array<string, bool>
     */
    public function locks(): array;
}
