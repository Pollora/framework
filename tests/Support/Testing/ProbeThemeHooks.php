<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

/**
 * A class of a theme, hooked with an object bound to the application that registered the theme.
 */
final readonly class ProbeThemeHooks
{
    public function __construct(private string $application) {}

    public function filterContent(): void
    {
        ModuleLoadingServiceProvider::$log[] = 'content of '.$this->application;
    }
}
