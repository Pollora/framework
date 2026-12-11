<?php

declare(strict_types=1);

namespace Pollora\Support\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Facade for WordPress Action Hooks.
 *
 * Provides a fluent interface for working with WordPress action hooks,
 * including adding, removing, and executing actions.
 *
 * @method static self add(string|array<int, string> $hooks, callable|string|array<int, mixed> $callback, int $priority = 10, ?int $acceptedArgs = null) Add an action hook
 * @method static self do(string $hook, mixed ...$args) Execute an action hook
 * @method static bool exists(string $hook, ?callable $callback = null, ?int $priority = null) Check if an action exists
 * @method static self|false remove(string $hook, callable|string|array<int, mixed>|null $callback = null, int $priority = 10) Remove an action hook
 * @method static array<int, array<string, mixed>>|null callbacks(string $hook) Get registered callbacks for a hook
 * @method static \Pollora\Hook\Async\PendingAsync async(string|array<int, string> $except = []) Make the hooks of the last add() call asynchronous
 *
 * @see \Pollora\Hook\Domain\Contract\Action
 */
class Action extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return \Pollora\Hook\Domain\Contract\Action::class;
    }
}
