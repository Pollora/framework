<?php

declare(strict_types=1);

namespace Tests\Support;

use Spatie\StructureDiscoverer\Cache\DiscoverCacheDriver;

/**
 * A discovery cache driver that keeps what it is given in memory, for tests.
 */
final class ArrayDiscoverCacheDriver implements DiscoverCacheDriver
{
    /** @var array<string, array<mixed>> */
    private array $entries = [];

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->entries);
    }

    public function get(string $id): array
    {
        return $this->entries[$id];
    }

    public function put(string $id, array $discovered): void
    {
        $this->entries[$id] = $discovered;
    }

    public function forget(string $id): void
    {
        unset($this->entries[$id]);
    }
}
