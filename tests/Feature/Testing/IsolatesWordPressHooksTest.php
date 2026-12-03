<?php

declare(strict_types=1);

use Pollora\Testing\WordPressLoadRecorder;
use Tests\Support\Testing\HookingServiceProvider;
use Tests\Support\Testing\IsolatedTestCase;

require_once __DIR__.'/../../Support/Testing/wordpress-hooks.php';

uses(IsolatedTestCase::class);

// The tests of this file are one process seen from the inside: they run in order, one application each
beforeAll(function (): void {
    $GLOBALS['probe_globals'] = [$GLOBALS['wp_filter'] ?? null, $GLOBALS['wp_actions'] ?? null, $GLOBALS['wp_filters'] ?? null];
    $GLOBALS['wp_filter'] = $GLOBALS['wp_actions'] = $GLOBALS['wp_filters'] = [];
    HookingServiceProvider::reset();
    WordPressLoadRecorder::forget();
});

afterAll(function (): void {
    [$GLOBALS['wp_filter'], $GLOBALS['wp_actions'], $GLOBALS['wp_filters']] = $GLOBALS['probe_globals'];
    unset($GLOBALS['probe_globals']);
    HookingServiceProvider::reset();
    WordPressLoadRecorder::forget();
});

it('runs the first application with its hooks and those of the load', function (): void {
    hookInto('probe_added_by_a_test', static fn (): null => null);

    fireHook('probe_footer');
    fireHook('probe_must_use');

    expect(HookingServiceProvider::$handled)->toHaveCount(2)
        ->and(HookingServiceProvider::$mustUseRuns)->toBe(1);
});

it('leaves nothing of a flushed application or of a test to the next one', function (): void {
    HookingServiceProvider::$handled = [];

    fireHook('probe_footer');

    $current = resolve('probe.name');

    expect(HookingServiceProvider::$handled)->toBe([$current, $current])
        ->and(hookedCallbacks())->toBe(['probe_must_use' => 1, 'probe_footer' => 2])
        ->and($GLOBALS['wp_actions'])->toBe(['probe_footer' => 1]);
});

it('keeps what loading WordPress added, and as many callbacks, application after application', function (): void {
    fireHook('probe_must_use');

    expect(HookingServiceProvider::$mustUseRuns)->toBe(2)
        ->and(hookedCallbacks())->toBe(['probe_must_use' => 1, 'probe_footer' => 2])
        ->and($GLOBALS['wp_actions'])->toBe(['probe_must_use' => 1]);
});
