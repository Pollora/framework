<?php

declare(strict_types=1);

namespace Pollora\Foundation\Console\Commands\Concerns;

use Pollora\Console\Support\ConsoleInput;

trait HasNameSupport
{
    /** @var non-empty-string */
    const NAME_OPTION = 'name';

    /**
     * Get the class name input.
     *
     * @return string The name of the class to generate
     */
    protected function getNameInput(): string
    {
        return trim(ConsoleInput::string($this->argument(static::NAME_OPTION)));
    }
}
