<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Models;

use Pollora\Modules\Domain\Contracts\ModuleInterface;
use Pollora\Support\Domain\Value;

/**
 * An immutable list of modules. The keys given to it are kept by every method.
 *
 * @implements \IteratorAggregate<array-key, ModuleInterface>
 */
final readonly class ModuleList implements \Countable, \IteratorAggregate
{
    /**
     * @param  array<array-key, ModuleInterface>  $modules
     */
    public function __construct(private array $modules = []) {}

    /**
     * @return array<array-key, ModuleInterface>
     */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * @return \ArrayIterator<array-key, ModuleInterface>
     */
    /**
     * @return \ArrayIterator<array-key, ModuleInterface>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->modules);
    }

    public function count(): int
    {
        return count($this->modules);
    }

    public function isEmpty(): bool
    {
        return $this->modules === [];
    }

    /**
     * The modules the callback accepts.
     *
     * @param  callable(ModuleInterface): bool  $callback
     */
    public function filter(callable $callback): self
    {
        return new self(array_filter($this->modules, $callback));
    }

    public function getByStatus(bool $status): self
    {
        return $this->filter(fn (ModuleInterface $module): bool => $module->isEnabled() === $status);
    }

    public function enabled(): self
    {
        return $this->getByStatus(true);
    }

    public function disabled(): self
    {
        return $this->getByStatus(false);
    }

    /**
     * Sorted by priority, `asc` or `desc`; modules of the same priority keep their order.
     */
    public function ordered(string $direction = 'asc'): self
    {
        $modules = $this->modules;
        $sign = $direction === 'desc' ? -1 : 1;

        uasort($modules, fn (ModuleInterface $a, ModuleInterface $b): int => $sign * (Value::int($a->get('priority', 0)) <=> Value::int($b->get('priority', 0))));

        return new self($modules);
    }

    /**
     * The first module of that name, whatever its case.
     */
    public function findByName(string $name): ?ModuleInterface
    {
        foreach ($this->modules as $module) {
            if (strtolower($module->getName()) === strtolower($name)) {
                return $module;
            }
        }

        return null;
    }

    public function hasByName(string $name): bool
    {
        return $this->findByName($name) instanceof ModuleInterface;
    }

    /**
     * Name, description, path and state of each module, by lower-case name.
     *
     * @return array<string, array{name: string, description: string, path: string, enabled: bool}>
     */
    public function toThemeArray(): array
    {
        $themes = [];

        foreach ($this->modules as $module) {
            $themes[$module->getLowerName()] = [
                'name' => $module->getName(),
                'description' => $module->getDescription(),
                'path' => $module->getPath(),
                'enabled' => $module->isEnabled(),
            ];
        }

        return $themes;
    }
}
