<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Contracts;

/**
 * A theme repository that caches what it found, and can be told to look again.
 */
interface ResettableThemeCacheInterface
{
    public function resetCache(): void;
}
