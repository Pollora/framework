<?php

declare(strict_types=1);

namespace Pollora\Testing;

use Pollora\Role\Infrastructure\Adapters\WordPressRoleInjector;
use Pollora\Role\Infrastructure\Adapters\WordPressRoleLabelTranslator;
use Pollora\Schedule\ScheduleEngine;
use Pollora\Schedule\Support\CronInterceptor;

/**
 * The hooks that are added once per process, behind a static, while applications come and go.
 *
 * Removed after a test, they would never come back: the static still says they are there.
 *
 * - A static method holds no application, and WordPress keys it by name, so hooking it again adds nothing.
 * - `pollora/roles` wires the registry of its `Role` facade as `[object, method]` callbacks (the registry each
 *   application builds is hooked with closures).
 * - `pollora/schedule` keeps one engine for the process: it attaches a handler to its hook once, and wires its guard
 *   of WordPress's cron functions once.
 *
 * @internal
 */
final class OncePerProcessHooks
{
    /**
     * The closures given to the scheduling engine whose hook was removed. The engine remembers a closure by its object
     * id, which PHP gives to another object once this one is freed: the next closure would pass for an attached one.
     *
     * @var list<\Closure>
     */
    private static array $removedHandlers = [];

    public static function isStaticMethod(mixed $callback): bool
    {
        if (is_string($callback)) {
            return str_contains($callback, '::');
        }

        return is_array($callback) && is_string($callback[0] ?? null);
    }

    public static function belongsToPackage(mixed $callback): bool
    {
        if (is_array($callback)) {
            $object = $callback[0] ?? null;

            return $object instanceof WordPressRoleInjector
                || $object instanceof WordPressRoleLabelTranslator
                || $object instanceof ScheduleEngine
                || $object instanceof CronInterceptor;
        }

        if (! $callback instanceof \Closure) {
            return false;
        }

        $function = new \ReflectionFunction($callback);
        $object = $function->getClosureThis();

        if ($object instanceof CronInterceptor) {
            return true;
        }

        if (! $object instanceof ScheduleEngine) {
            return false;
        }

        // A handler given as a closure comes with its application, and the next one attaches its own
        $handler = $function->getStaticVariables()['handler'] ?? null;

        if (! $handler instanceof \Closure) {
            return true;
        }

        if (! in_array($handler, self::$removedHandlers, true)) {
            self::$removedHandlers[] = $handler;
        }

        return false;
    }
}
