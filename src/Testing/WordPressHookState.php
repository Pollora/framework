<?php

declare(strict_types=1);

namespace Pollora\Testing;

/**
 * The hooks of WordPress at one moment: the callbacks of `$wp_filter`, and how often each action and filter ran.
 *
 * It holds the callbacks themselves, so the id WordPress derived from an object stays its own while the state is kept.
 *
 * @internal
 */
final readonly class WordPressHookState
{
    /**
     * @param  array<string, \WP_Hook>  $hooks
     * @param  array<string, int>  $actions
     * @param  array<string, int>  $filters
     */
    private function __construct(private array $hooks, private array $actions, private array $filters) {}

    public static function capture(): self
    {
        return new self(
            // Hooks set before plugin.php was included are still arrays: the load turns them into WP_Hook
            self::copy(array_filter($GLOBALS['wp_filter'] ?? [], static fn (mixed $hook): bool => $hook instanceof \WP_Hook)),
            $GLOBALS['wp_actions'] ?? [],
            $GLOBALS['wp_filters'] ?? [],
        );
    }

    /**
     * The callbacks of this state that an earlier one did not have, with the counts of this state.
     */
    public function addedSince(self $before): self
    {
        $hooks = self::copy($this->hooks);

        foreach ($before->hooks as $name => $hook) {
            if (! isset($hooks[$name])) {
                continue;
            }

            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $hooks[$name]->remove_filter($name, $callback['function'], $priority);
                }
            }

            if ($hooks[$name]->callbacks === []) {
                unset($hooks[$name]);
            }
        }

        return new self($hooks, $this->actions, $this->filters);
    }

    /**
     * This state, without the callbacks bound to an object whose code is in a directory.
     */
    public function withoutObjectCallbacksFrom(string $directory): self
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $hooks = self::copy($this->hooks);

        foreach ($this->hooks as $name => $hook) {
            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    if (str_starts_with((string) $this->objectCallbackFile($callback['function']), $directory)) {
                        $hooks[$name]->remove_filter($name, $callback['function'], $priority);
                    }
                }
            }

            if ($hooks[$name]->callbacks === []) {
                unset($hooks[$name]);
            }
        }

        return new self($hooks, $this->actions, $this->filters);
    }

    /**
     * This state, plus the callbacks of another one that a filter accepts.
     *
     * @param  \Closure(mixed): bool  $accepts
     */
    public function with(self $other, \Closure $accepts): self
    {
        $hooks = self::copy($this->hooks);

        foreach ($other->hooks as $name => $hook) {
            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $id => $callback) {
                    if (isset($hooks[$name]->callbacks[$priority][$id]) || ! $accepts($callback['function'])) {
                        continue;
                    }

                    $hooks[$name] ??= new \WP_Hook;
                    $hooks[$name]->add_filter($name, $callback['function'], $priority, $callback['accepted_args']);
                }
            }
        }

        return new self($hooks, $this->actions, $this->filters);
    }

    /**
     * Put WordPress back in this state. Callbacks removed since are back, in their order; the others are gone.
     */
    public function restore(): void
    {
        $GLOBALS['wp_filter'] = self::copy($this->hooks);
        $GLOBALS['wp_actions'] = $this->actions;
        $GLOBALS['wp_filters'] = $this->filters;
    }

    /**
     * The file holding the code of a callback bound to an object, null for any other callback.
     */
    private function objectCallbackFile(mixed $callback): ?string
    {
        if ($callback instanceof \Closure) {
            $function = new \ReflectionFunction($callback);

            return $function->getClosureThis() === null ? null : ($function->getFileName() ?: null);
        }

        if (is_object($callback)) {
            $callback = [$callback, '__invoke'];
        }

        if (! is_array($callback) || ! is_object($callback[0] ?? null) || ! method_exists($callback[0], $callback[1])) {
            return null;
        }

        return (new \ReflectionMethod($callback[0], $callback[1]))->getFileName() ?: null;
    }

    /**
     * A `WP_Hook` is changed in place, so a state keeps and gives copies.
     *
     * @param  array<string, \WP_Hook>  $hooks
     * @return array<string, \WP_Hook>
     */
    private static function copy(array $hooks): array
    {
        return array_map(static fn (\WP_Hook $hook): \WP_Hook => clone $hook, $hooks);
    }
}
