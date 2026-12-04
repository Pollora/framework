<?php

declare(strict_types=1);

use Pollora\Modules\Domain\Enums\ModuleType;
use Tests\Support\Testing\IsolatedModuleLoadingTestCase;

require_once __DIR__.'/../../Support/Testing/module-loading.php';

uses(IsolatedModuleLoadingTestCase::class);

// The tests of this file are one process seen from the inside: they run in order, one application each
beforeAll(function (): void {
    beforeLoadingModules();
});
afterAll(function (): void {
    afterLoadingModules();
});

const REPLAYED = [
    'plugin probe-plugin registered from /plugins/probe-plugin',
    'theme registered',
    'plugin plugins_loaded',
    'theme after_setup_theme',
    'theme widgets_init',
    'theme init',
    'theme wp_loaded',
];

it('registers the theme and the plugin in the application that loads WordPress', function (): void {
    expect(takeModuleLog())->toContain('theme registered', 'core init', 'theme init')
        ->and(config('theme.menus'))->toBe(['primary']);
});

it('registers them again in the next one, and runs only what they hooked into the actions of the load', function (): void {
    expect(takeModuleLog())->toBe(REPLAYED)
        ->and(config('theme.menus'))->toBe(['primary'])
        ->and(config('theme.templates'))->toBe(['wide'])
        ->and($GLOBALS['wp_actions']['init'])->toBe(1)
        ->and($GLOBALS['wp_filter']['init']->callbacks)->toHaveKeys([10, 20, 50]);

    $GLOBALS['probe_counts'] = hookedCallbacks();

    // The theme class hooked by the first application is replaced, not joined
    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);

    // Outside of the load: nothing to repeat
    pollora_register(ModuleType::Plugin, 'from-a-test', '/plugins/from-a-test');
    takeModuleLog();
});

it('gives every later application the same theme and as many callbacks', function (): void {
    expect(takeModuleLog())->toBe(REPLAYED)
        ->and(config('theme.menus'))->toBe(['primary'])
        ->and(hookedCallbacks())->toBe($GLOBALS['probe_counts']);

    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);

    unset($GLOBALS['probe_counts']);
});
