<?php

declare(strict_types=1);

namespace Pollora\Plugin\Domain\Support;

use Pollora\Plugin\Domain\Contracts\PluginModuleInterface;

/**
 * An immutable list of plugins. The keys given to it are kept by every method.
 *
 * @implements \IteratorAggregate<array-key, PluginModuleInterface>
 */
final readonly class PluginList implements \Countable, \IteratorAggregate
{
    /**
     * @param  array<array-key, PluginModuleInterface>  $plugins
     */
    public function __construct(private array $plugins = []) {}

    /**
     * @return array<array-key, PluginModuleInterface>
     */
    public function all(): array
    {
        return $this->plugins;
    }

    /**
     * @return \ArrayIterator<array-key, PluginModuleInterface>
     */
    /**
     * @return \ArrayIterator<array-key, PluginModuleInterface>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->plugins);
    }

    public function count(): int
    {
        return count($this->plugins);
    }

    public function isEmpty(): bool
    {
        return $this->plugins === [];
    }

    /**
     * The plugins the callback accepts.
     *
     * @param  callable(PluginModuleInterface): bool  $callback
     */
    public function filter(callable $callback): self
    {
        return new self(array_filter($this->plugins, $callback));
    }

    public function active(): self
    {
        return $this->filter(fn (PluginModuleInterface $plugin): bool => $plugin->isActive());
    }

    public function inactive(): self
    {
        return $this->filter(fn (PluginModuleInterface $plugin): bool => ! $plugin->isActive());
    }

    public function enabled(): self
    {
        return $this->filter(fn (PluginModuleInterface $plugin): bool => $plugin->isEnabled());
    }

    public function disabled(): self
    {
        return $this->filter(fn (PluginModuleInterface $plugin): bool => $plugin->isDisabled());
    }

    /**
     * Sorted by name, `asc` or `desc`.
     */
    public function sortByName(string $direction = 'asc'): self
    {
        $plugins = $this->plugins;
        $sign = $direction === 'desc' ? -1 : 1;

        uasort($plugins, fn (PluginModuleInterface $a, PluginModuleInterface $b): int => $sign * ($a->getName() <=> $b->getName()));

        return new self($plugins);
    }

    public function findByName(string $name): ?PluginModuleInterface
    {
        foreach ($this->plugins as $plugin) {
            if ($plugin->getName() === $name) {
                return $plugin;
            }
        }

        return null;
    }

    public function findBySlug(string $slug): ?PluginModuleInterface
    {
        foreach ($this->plugins as $plugin) {
            if ($plugin->getSlug() === $slug) {
                return $plugin;
            }
        }

        return null;
    }
}
