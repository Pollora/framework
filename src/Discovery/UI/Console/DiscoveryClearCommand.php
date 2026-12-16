<?php

declare(strict_types=1);

namespace Pollora\Discovery\UI\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Pollora\Discovery\Application\Services\DiscoveryManager;
use Pollora\Support\Domain\Value;
use Spatie\StructureDiscoverer\Cache\NullDiscoverCacheDriver;

/**
 * Discovery Clear Command
 *
 * Console command for clearing discovery caches.
 */
#[Description('Clear all discovery caches')]
#[Signature('discovery:clear')]
final class DiscoveryClearCommand extends Command
{
    /**
     * Execute the console command
     *
     * @param  DiscoveryManager  $discoveryManager  The discovery manager
     * @return int Command exit code
     */
    public function handle(DiscoveryManager $discoveryManager): int
    {
        try {
            // Check if cache is enabled
            if (! $this->isCacheEnabled($discoveryManager)) {
                $this->warn('⚠️  Cache is disabled (debug mode or NullDiscoverCacheDriver)');
                $this->line('   No persistent cache to clear.');
                $this->line('');
            }

            $this->info('Clearing all discovery caches...');
            $this->clearAllCaches($discoveryManager);
            $this->info('✓ Discovery caches cleared successfully');

            return self::SUCCESS;

        } catch (\Throwable $throwable) {
            $this->error('Failed to clear discovery caches: '.$throwable->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Clear persistent discovery cache only
     *
     * Only clears persistent cache that survives between requests.
     */
    private function clearAllCaches(DiscoveryManager $discoveryManager): void
    {
        // Clear persistent caches only through the discovery manager
        $this->line('  • Clearing persistent discovery cache...');
        $discoveryManager->clearCache();

        // Get the engine for Spatie cache clearing
        $engine = $discoveryManager->getEngine();

        // Clear Spatie structure discoverer cache (the only persistent cache)
        $this->line('  • Clearing structure discoverer cache...');
        $this->clearSpatieCache($engine);
    }

    /**
     * Clear Spatie's structure discoverer cache
     *
     * @param  object  $engine  The discovery engine instance
     */
    private function clearSpatieCache(object $engine): void
    {
        if (! method_exists($engine, 'getCacheDriver') || ! method_exists($engine, 'getLocations')) {
            $this->line('    <comment>Spatie cache driver not available</comment>');

            return;
        }

        $cacheDriver = $engine->getCacheDriver();

        if ($cacheDriver === null) {
            $this->line('    <comment>No cache driver configured</comment>');

            return;
        }

        if (! is_object($cacheDriver) || ! method_exists($cacheDriver, 'forget')) {
            $this->line('    <comment>Cache driver does not support clearing</comment>');

            return;
        }

        // Clear cache for each discovery location
        $locations = $engine->getLocations();
        $cleared = 0;

        foreach (is_iterable($locations) ? $locations : [] as $location) {
            if (! is_object($location) || ! method_exists($location, 'getPath')) {
                continue;
            }

            $path = Value::string($location->getPath());
            $cacheId = 'discovery_'.md5($path);
            try {
                $cacheDriver->forget($cacheId);
                $cleared++;
            } catch (\Throwable) {
                $this->line(sprintf('    <warning>Failed to clear cache for location: %s</warning>', $path));
            }
        }

        if ($cleared > 0) {
            $this->line(sprintf('    <info>Cleared cache for %d discovery locations</info>', $cleared));
        } else {
            $this->line('    <comment>No cache entries to clear</comment>');
        }
    }

    /**
     * Check if caching is enabled
     *
     * @param  DiscoveryManager  $discoveryManager  The discovery manager
     * @return bool True if cache is enabled, false otherwise
     */
    private function isCacheEnabled(DiscoveryManager $discoveryManager): bool
    {
        $engine = $discoveryManager->getEngine();

        if (! method_exists($engine, 'getCacheDriver')) {
            return false;
        }

        $cacheDriver = $engine->getCacheDriver();

        return $cacheDriver !== null && ! ($cacheDriver instanceof NullDiscoverCacheDriver);
    }
}
