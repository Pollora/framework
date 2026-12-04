<?php

declare(strict_types=1);

/*
 * WordPress is not loaded in this suite. These stand in for `WP_Hook` and for hooking and firing a callback, over the
 * same globals, without declaring `add_action()` for the rest of the process.
 */

if (! class_exists('WP_Hook')) {
    final class WP_Hook
    {
        /** @var array<int, array<string, array{function: mixed, accepted_args: int}>> */
        public array $callbacks = [];

        public function add_filter(string $hook, mixed $callback, int $priority, int $acceptedArgs): void
        {
            $this->callbacks[$priority][self::id($callback)] = ['function' => $callback, 'accepted_args' => $acceptedArgs];
            ksort($this->callbacks);
        }

        public function remove_filter(string $hook, mixed $callback, int $priority): bool
        {
            $id = self::id($callback);

            if (! isset($this->callbacks[$priority][$id])) {
                return false;
            }

            unset($this->callbacks[$priority][$id]);

            if ($this->callbacks[$priority] === []) {
                unset($this->callbacks[$priority]);
            }

            return true;
        }

        /** @param  array<int, mixed>  $args */
        public function do_action(array $args): void
        {
            foreach ($this->callbacks as $callbacks) {
                foreach ($callbacks as $callback) {
                    ($callback['function'])(...$args);
                }
            }
        }

        public static function id(mixed $callback): string
        {
            if (is_string($callback)) {
                return $callback;
            }

            if (is_object($callback)) {
                return spl_object_hash($callback);
            }

            return is_object($callback[0]) ? spl_object_hash($callback[0]).$callback[1] : $callback[0].'::'.$callback[1];
        }
    }
}

function hookInto(string $name, mixed $callback, int $priority = 10): void
{
    $GLOBALS['wp_filter'][$name] ??= new WP_Hook;
    $GLOBALS['wp_filter'][$name]->add_filter($name, $callback, $priority, 1);
}

function fireHook(string $name): void
{
    $GLOBALS['wp_actions'][$name] = ($GLOBALS['wp_actions'][$name] ?? 0) + 1;

    foreach (($GLOBALS['wp_filter'][$name] ?? null)?->callbacks ?? [] as $callbacks) {
        foreach ($callbacks as $callback) {
            ($callback['function'])();
        }
    }
}

/**
 * @return array<string, int> the number of callbacks of each hook
 */
function hookedCallbacks(): array
{
    return array_map(
        static fn (WP_Hook $hook): int => array_sum(array_map(count(...), $hook->callbacks)),
        $GLOBALS['wp_filter'] ?? [],
    );
}
