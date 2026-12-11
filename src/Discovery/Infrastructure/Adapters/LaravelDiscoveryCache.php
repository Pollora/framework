<?php

declare(strict_types=1);

namespace Pollora\Discovery\Infrastructure\Adapters;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Pollora\Discovery\Domain\Contracts\DiscoveryCacheInterface;
use Pollora\Discovery\Domain\Contracts\DiscoveryItemsInterface;
use Pollora\Discovery\Domain\Contracts\DiscoveryLocationInterface;
use Pollora\Discovery\Domain\Models\DiscoveryItems;
use Pollora\Support\Domain\Value;

/**
 * Laravel Discovery Cache
 *
 * Implementation of discovery cache using Laravel's cache system.
 * Provides persistent caching of discovery results to improve performance.
 *
 * @deprecated Removed in 15.0, with DiscoveryCacheInterface.
 */
final readonly class LaravelDiscoveryCache implements DiscoveryCacheInterface
{
    /**
     * Cache key prefix for discovery items
     */
    private const string CACHE_PREFIX = 'pollora.discovery.';

    /**
     * Default cache TTL in seconds (24 hours)
     */
    private const int DEFAULT_TTL = 86400;

    /**
     * Create a new Laravel discovery cache
     *
     * @param  CacheRepository  $cache  The Laravel cache repository
     * @param  string  $prefix  Optional cache key prefix
     * @param  int  $defaultTtl  Default time-to-live in seconds
     */
    public function __construct(
        private CacheRepository $cache,
        private string $prefix = self::CACHE_PREFIX,
        private int $defaultTtl = self::DEFAULT_TTL
    ) {}

    /**
     * {@inheritDoc}
     */
    public function has(string $key): bool
    {
        return $this->cache->has($this->prefixKey($key));
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key): ?DiscoveryItemsInterface
    {
        $cached = $this->cache->get($this->prefixKey($key));

        if ($cached === null) {
            return null;
        }

        // Unserialize the cached data
        if (is_array($cached)) {
            $items = new DiscoveryItems;
            $items->__unserialize(array_map(Value::array(...), Value::map($cached)));

            return $items;
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function put(string $key, DiscoveryItemsInterface $items, ?int $ttl = null): bool
    {
        $ttl ??= $this->defaultTtl;
        $serializedItems = $items->__serialize();

        $stored = $this->cache->put($this->prefixKey($key), $serializedItems, $ttl);

        if ($stored) {
            $this->remember($key);
        }

        return $stored;
    }

    /**
     * {@inheritDoc}
     */
    public function forget(string $key): bool
    {
        return $this->cache->forget($this->prefixKey($key));
    }

    /**
     * {@inheritDoc}
     */
    public function flush(): bool
    {
        // Laravel cannot list or flush keys by prefix, so the keys written here are
        // tracked in an index entry and only those are forgotten: the rest of the
        // application's cache is left alone.
        $flushed = true;

        foreach ($this->writtenKeys() as $key) {
            $flushed = $this->cache->forget($this->prefixKey($key)) && $flushed;
        }

        $this->cache->forget($this->indexKey());

        return $flushed;
    }

    /**
     * {@inheritDoc}
     */
    public function generateKey(string $discoveryIdentifier, array $locations): string
    {
        // Create a deterministic key based on discovery and locations
        $locationPaths = [];

        foreach ($locations as $location) {
            if ($location instanceof DiscoveryLocationInterface) {
                $locationPaths[] = $location->getPath();
            } else {
                // Fallback for non-location objects
                $locationPaths[] = 'unknown';
            }
        }

        sort($locationPaths); // Ensure consistent ordering

        $locationsHash = md5(implode('|', $locationPaths));

        return sprintf('%s.%s', $discoveryIdentifier, $locationsHash);
    }

    /**
     * Add prefix to cache key
     *
     * @param  string  $key  The original key
     * @return string The prefixed key
     */
    private function prefixKey(string $key): string
    {
        return $this->prefix.$key;
    }

    /**
     * Record a key in the index of the keys written under this prefix
     */
    private function remember(string $key): void
    {
        $keys = $this->writtenKeys();

        if (! in_array($key, $keys, true)) {
            $keys[] = $key;
            $this->cache->forever($this->indexKey(), $keys);
        }
    }

    /**
     * The keys written under this prefix, without the prefix
     *
     * @return list<string>
     */
    private function writtenKeys(): array
    {
        $keys = $this->cache->get($this->indexKey(), []);

        return is_array($keys) ? array_values(array_filter($keys, is_string(...))) : [];
    }

    private function indexKey(): string
    {
        return $this->prefixKey('__index__');
    }
}
