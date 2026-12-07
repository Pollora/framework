<?php

declare(strict_types=1);

namespace Pollora\Testing;

use Pollora\Role\Role;
use Pollora\Schedule\Schedule;

/**
 * Gives each test the WordPress hooks of a freshly loaded site, plus those of its own application.
 *
 * Add it to the base test case of a project (`use IsolatesWordPressHooks;`): Laravel sets it up and tears it down.
 * After each test, `$wp_filter`, `$wp_actions` and `$wp_filters` go back to what loading WordPress left: the hooks of
 * the application about to be flushed and those the test added are gone, those of plugins, must-use plugins and
 * `functions.php` stay. So do the static methods hooked while the application booted, and what `pollora/roles` and
 * `pollora/schedule` hook once per process, which each package hooks again itself (`restoreHooks()`).
 *
 * A handler an application gave to `Schedule::call()`, whatever its form, goes with that application: the next
 * declaration of its event attaches it again.
 *
 * Without a recorded load (an application that did not load WordPress itself), the hooks go back to what they were
 * when the test started.
 */
trait IsolatesWordPressHooks // @phpstan-ignore trait.unused (public API: a project's test case uses it, never the framework)
{
    private ?WordPressHookState $wordPressHooksAtStart = null;

    protected function setUpIsolatesWordPressHooks(): void
    {
        $this->wordPressHooksAtStart = WordPressHookState::capture();
    }

    protected function tearDownIsolatesWordPressHooks(): void
    {
        $atStart = $this->wordPressHooksAtStart;

        if (! $atStart instanceof WordPressHookState) {
            return;
        }

        $kept = WordPressLoadRecorder::loaded()?->with($atStart, OncePerProcessHooks::isStaticMethod(...)) ?? $atStart;
        $kept->restore();

        // After the restore: each package looks at what WordPress still has
        Role::restoreHooks();
        Schedule::restoreHooks();

        $this->wordPressHooksAtStart = null;
    }
}
