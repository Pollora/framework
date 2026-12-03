<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

use Illuminate\Support\ServiceProvider;
use Pollora\Testing\WordPressLoadRecorder;

/**
 * An application that loads WordPress when it is the first of the process, and hooks callbacks before, during and
 * after that load, as Pollora's providers and a theme do.
 */
final class HookingServiceProvider extends ServiceProvider
{
    private static bool $loaded = false;

    public static int $mustUseRuns = 0;

    /** @var list<string> */
    public static array $handled = [];

    public function register(): void
    {
        $this->app->instance('probe.name', 'application '.spl_object_id($this->app));

        hookInto('probe_footer', fn () => self::$handled[] = $this->app->make('probe.name'));

        if (self::$loaded) {
            return;
        }

        WordPressLoadRecorder::forget();
        WordPressLoadRecorder::start();
        // What wp-settings.php includes once: here a must-use plugin
        hookInto('probe_must_use', static fn (): int => self::$mustUseRuns++);
        WordPressLoadRecorder::finish();

        self::$loaded = true;
    }

    public function boot(): void
    {
        hookInto('probe_footer', fn () => self::$handled[] = $this->app->make('probe.name'), 20);
    }

    public static function reset(): void
    {
        self::$loaded = false;
        self::$mustUseRuns = 0;
        self::$handled = [];
    }
}
