<?php

declare(strict_types=1);

use Tests\Support\Testing\ModuleLoadingTestCase;

require_once __DIR__.'/../../Support/Testing/module-loading.php';

uses(ModuleLoadingTestCase::class);

// The tests of this file are one process seen from the inside: they run in order, one application each
beforeAll(function (): void {
    beforeLoadingModules();
});
afterAll(function (): void {
    afterLoadingModules();
});

it('registers the theme in the application that loads WordPress', function (): void {
    expect(takeModuleLog())->toContain('theme registered');
});

it('replaces the callbacks of the earlier registration without the isolation trait', function (): void {
    expect(takeModuleLog())->toContain('theme registered', 'theme init')->not->toContain('core init');

    $GLOBALS['probe_counts'] = hookedCallbacks();
});

it('does not pile them up application after application', function (): void {
    takeModuleLog();

    // Each earlier `init` callback of the theme hooked one more into `init` and `wp_loaded`, and none came back twice
    expect(hookedCallbacks()['probe_content'])->toBe($GLOBALS['probe_counts']['probe_content'])
        ->and(hookedCallbacks()['after_setup_theme'])->toBe($GLOBALS['probe_counts']['after_setup_theme'])
        ->and(hookedCallbacks()['init'])->toBe($GLOBALS['probe_counts']['init']);

    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);

    unset($GLOBALS['probe_counts']);
});
