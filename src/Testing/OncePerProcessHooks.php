<?php

declare(strict_types=1);

namespace Pollora\Testing;

/**
 * Tells the hooks that are added once per process, behind a static, while applications come and go.
 *
 * Removed after a test, they would never come back: the static still says they are there. A static method holds no
 * application, and WordPress keys it by name, so keeping it and hooking it again adds nothing. The packages that hook
 * objects once per process put those back themselves ({@see IsolatesWordPressHooks}).
 *
 * @internal
 */
final class OncePerProcessHooks
{
    public static function isStaticMethod(mixed $callback): bool
    {
        if (is_string($callback)) {
            return str_contains($callback, '::');
        }

        return is_array($callback) && is_string($callback[0] ?? null);
    }
}
