<?php

declare(strict_types=1);

namespace Pollora\Testing;

use Pollora\Modules\Domain\Enums\ModuleType;
use Pollora\Support\Domain\Value;

/**
 * Registers again, in each later application of a test process, what `pollora_register()` was given while WordPress
 * loaded.
 *
 * A theme registers from its `functions.php` and a plugin from its main file: WordPress includes them once, so only the
 * application that loaded it would have them. {@see WordPressLoadRecorder} drives this, in unit tests only.
 *
 * @internal
 */
final class ModuleRegistrations
{
    /**
     * The actions of the load a registration hooks into. They take no argument, and are not fired again: only what the
     * new registrations hooked into them runs. `widgets_init` comes first because WordPress fires it early in `init`.
     */
    private const array LOAD_ACTIONS = [
        'plugins_loaded',
        'setup_theme',
        'after_setup_theme',
        'widgets_init',
        'init',
        'wp_loaded',
    ];

    private static bool $recording = false;

    /** @var array<string, array{ModuleType, ?string, ?string}> */
    private static array $registrations = [];

    /** What the load hooked, the framework's own callbacks included */
    private static ?WordPressHookState $hookedByLoad = null;

    private static ?WordPressHookState $hookedByLastReplay = null;

    public static function startRecording(): void
    {
        self::$recording = true;
    }

    public static function stopRecording(): void
    {
        self::$recording = false;
    }

    public static function keepHooksOfLoad(WordPressHookState $hooks): void
    {
        if (self::$registrations !== []) {
            self::$hookedByLoad = $hooks;
        }
    }

    /**
     * Remembers a call of `pollora_register()`. Does nothing outside of a recorded load.
     */
    public static function record(ModuleType $type, ?string $name, ?string $path): void
    {
        if (! self::$recording) {
            return;
        }

        // A parent and a child theme both register the theme: once is enough
        self::$registrations[$type->value.':'.$name] ??= [$type, $name, $path];
    }

    /**
     * Registers the recorded modules in the current application, then runs what they hooked into the actions the load
     * already fired.
     */
    public static function replay(): void
    {
        if (self::$registrations === []) {
            return;
        }

        $before = WordPressHookState::capture();

        foreach (self::$registrations as [$type, $name, $path]) {
            pollora_register($type, $name, $path);
        }

        foreach (self::LOAD_ACTIONS as $action) {
            if (Value::int(Value::array($GLOBALS['wp_actions'] ?? null)[$action] ?? 0) > 0) {
                $before->runCallbacksAddedTo($action);
            }
        }

        // The callbacks of the registrations replaced here: bound to an application that is gone, or about to run the
        // same code twice
        $added = WordPressHookState::capture()->addedSince($before);

        self::$hookedByLoad?->removeRegisteredAgain($before);
        self::$hookedByLastReplay?->removeRegisteredAgain($before);
        self::$hookedByLastReplay = $added;
    }

    public static function forget(): void
    {
        self::$recording = false;
        self::$registrations = [];
        self::$hookedByLoad = null;
        self::$hookedByLastReplay = null;
    }
}
