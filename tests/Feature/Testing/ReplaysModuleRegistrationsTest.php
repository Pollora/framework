<?php

declare(strict_types=1);

use Pollora\Modules\Domain\Enums\ModuleType;
use Tests\Support\Testing\IsolatedModuleLoadingTestCase;

require_once __DIR__.'/../../Support/Testing/module-loading.php';

uses(IsolatedModuleLoadingTestCase::class);

// One process seen from the inside. A single test: what each application finds depends on those before it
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

it('registers the theme and the plugin again in every later application, with as many callbacks', function (): void {
    // The application that loads WordPress
    expect(takeModuleLog())->toContain('theme registered', 'core init', 'theme init')
        ->and(config('theme.menus'))->toBe(['primary']);

    // The next one registers them again, and runs only what they hooked into the actions of the load
    $this->bootNextApplication();

    expect(takeModuleLog())->toBe(REPLAYED)
        ->and(config('theme.menus'))->toBe(['primary'])
        ->and(config('theme.templates'))->toBe(['wide'])
        ->and($GLOBALS['wp_actions']['init'])->toBe(1)
        ->and($GLOBALS['wp_filter']['init']->callbacks)->toHaveKeys([10, 20, 50]);

    $counts = hookedCallbacks();

    // The theme class hooked by the first application is replaced, not joined
    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);

    // Outside of the load: nothing to repeat
    pollora_register(ModuleType::Plugin, 'from-a-test', '/plugins/from-a-test');
    takeModuleLog();

    // Every later one gets the same theme and as many callbacks
    $this->bootNextApplication();

    expect(takeModuleLog())->toBe(REPLAYED)
        ->and(config('theme.menus'))->toBe(['primary'])
        ->and(hookedCallbacks())->toBe($counts);

    fireHook('probe_content');

    expect(takeModuleLog())->toBe(['content of application '.spl_object_id(app())]);
});
