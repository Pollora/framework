<?php

declare(strict_types=1);

namespace Pollora\Testing;

/**
 * Remembers what loading WordPress added to its hooks.
 *
 * A test process loads WordPress once and creates one application per test. What the load added (the core, plugins,
 * must-use plugins, the theme's `functions.php`) is never added again, so it has to outlive every test; what an
 * application hooked before or after the load has not.
 *
 * The modules registered during that load are registered again in each later application ({@see ModuleRegistrations}).
 *
 * It only brackets the load: the caller includes `wp-settings.php` itself, so the variables of that file keep the
 * scope they had.
 *
 * @internal
 */
final class WordPressLoadRecorder
{
    private static ?WordPressHookState $before = null;

    private static ?WordPressHookState $loaded = null;

    /**
     * Call right before the load.
     */
    public static function start(): void
    {
        self::$before = WordPressHookState::capture();
        ModuleRegistrations::startRecording();
    }

    /**
     * Call right after the load. Only the first load of the process counts; a later one, which included nothing,
     * registers the modules of the first again.
     *
     * @param  bool  $alreadyLoaded  WordPress was loaded before start(): all that was hooked then is kept
     */
    public static function finish(bool $alreadyLoaded = false): void
    {
        $before = self::$before;
        self::$before = null;
        ModuleRegistrations::stopRecording();

        if (! $before instanceof WordPressHookState) {
            return;
        }

        if ($alreadyLoaded) {
            ModuleRegistrations::replay();
        }

        if (self::$loaded instanceof WordPressHookState) {
            return;
        }

        if ($alreadyLoaded) {
            self::$loaded = $before;

            return;
        }

        // The theme and the plugins register with Pollora from files the load includes: what the framework hooks
        // then belongs to this application, like the hooks it adds before or after the load
        $added = WordPressHookState::capture()->addedSince($before);
        ModuleRegistrations::keepHooksOfLoad($added);

        self::$loaded = $added->withoutObjectCallbacksFrom(\dirname(__DIR__));
    }

    /**
     * Null while no load was recorded.
     */
    public static function loaded(): ?WordPressHookState
    {
        return self::$loaded;
    }

    public static function forget(): void
    {
        self::$before = null;
        self::$loaded = null;
        ModuleRegistrations::forget();
    }
}
