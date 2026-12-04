<?php

declare(strict_types=1);

namespace Pollora\Testing;

/**
 * Gives each test the WordPress hooks of a freshly loaded site, plus those of its own application.
 *
 * Add it to the base test case of a project (`use IsolatesWordPressHooks;`): Laravel sets it up and tears it down.
 * After each test, `$wp_filter`, `$wp_actions` and `$wp_filters` go back to what loading WordPress left: the hooks of
 * the application about to be flushed and those the test added are gone, those of plugins, must-use plugins and
 * `functions.php` stay. So do the static methods hooked while the application booted, and what `pollora/roles` and
 * `pollora/schedule` hook once per process.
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
        $atEnd = WordPressHookState::capture();

        $kept
            ->with($atStart, OncePerProcessHooks::belongsToPackage(...))
            ->with($atEnd, OncePerProcessHooks::belongsToPackage(...))
            ->restore();

        $this->wordPressHooksAtStart = null;
    }
}
