<?php

declare(strict_types=1);

use Tests\Support\Testing\ModuleLoadingTestCase;

require_once __DIR__.'/../../Support/Testing/module-loading.php';

uses(ModuleLoadingTestCase::class);

// One process seen from the inside. A single test: what each application finds depends on those before it
beforeAll(function (): void {
    beforeLoadingModules();
});
afterAll(function (): void {
    afterLoadingModules();
});

it('replaces the callbacks of the earlier registration without the isolation trait, and does not pile them up', function (): void {
    // The application that loads WordPress
    expect(takeModuleLog())->toContain('theme registered');

    // The next one replaces the callbacks of the earlier registration
    $this->bootNextApplication();

    expect(takeModuleLog())->toContain('theme registered', 'theme init')->not->toContain('core init');

    $counts = hookedCallbacks();

    // Application after application, they do not pile up
    $this->bootNextApplication();

    takeModuleLog();

    // Each earlier `init` callback of the theme hooked one more into `init` and `wp_loaded`, and none came back twice
    expect(hookedCallbacks()['probe_content'])->toBe($counts['probe_content'])
        ->and(hookedCallbacks()['after_setup_theme'])->toBe($counts['after_setup_theme'])
        ->and(hookedCallbacks()['init'])->toBe($counts['init']);

    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);
});
