<?php

declare(strict_types=1);

use Orchestra\Testbench\TestCase;
use Pollora\Modules\Domain\Enums\ModuleType;
use Pollora\Testing\WordPressLoadRecorder;
use Tests\Support\Testing\ModuleLoadingServiceProvider;

require_once __DIR__.'/../../Support/Testing/module-loading.php';

uses(TestCase::class);

// Each test is a whole process in short: the load that records, then later ones that include nothing
beforeEach(function (): void {
    beforeLoadingModules();
    ModuleLoadingServiceProvider::bindRegistrars($this->app);
});

afterEach(function (): void {
    afterLoadingModules();
});

/**
 * @param  Closure(): void  $files  what the load includes, nothing for a later one
 */
function loadWordPress(?Closure $files = null): void
{
    WordPressLoadRecorder::start();

    if ($files instanceof Closure) {
        $files();
    }

    WordPressLoadRecorder::finish(! $files instanceof Closure);
}

it('repeats each registration of the load once, with its arguments, in their order', function (): void {
    loadWordPress(function (): void {
        pollora_register(ModuleType::Plugin, 'one', '/plugins/one');
        pollora_register(ModuleType::Theme);
        pollora_register(ModuleType::Plugin, 'two', '/plugins/two');
        pollora_register(ModuleType::Theme);
        pollora_register(ModuleType::Plugin, 'one', '/elsewhere/one');
    });
    takeModuleLog();

    loadWordPress();

    expect(takeModuleLog())->toBe([
        'plugin one registered from /plugins/one',
        'theme registered',
        'plugin two registered from /plugins/two',
    ]);
});

it('unhooks what the load, then each replay, had hooked and the next registration hooks again', function (): void {
    loadWordPress(function (): void {
        pollora_register(ModuleType::Theme);
    });

    foreach (['second', 'third'] as $ignored) {
        loadWordPress();
        takeModuleLog();

        fireHook('probe_content');

        expect(takeModuleLog())->toHaveCount(1);
    }
});

it('repeats nothing that was registered outside of a load', function (): void {
    loadWordPress(static function (): void {});
    pollora_register(ModuleType::Theme);
    takeModuleLog();

    loadWordPress();

    expect(takeModuleLog())->toBe([])
        ->and(hookedCallbacks()['probe_content'])->toBe(1);
});

it('forgets the registrations with the load', function (): void {
    WordPressLoadRecorder::start();
    pollora_register(ModuleType::Theme);
    WordPressLoadRecorder::forget();
    // No longer recording either
    pollora_register(ModuleType::Theme);
    takeModuleLog();

    loadWordPress();

    expect(takeModuleLog())->toBe([]);
});

it('tells registrations apart by the type of module as well as by its name', function (): void {
    loadWordPress(function (): void {
        pollora_register(ModuleType::Plugin, 'same', '/plugins/same');
        pollora_register(ModuleType::Theme, 'same');
    });
    takeModuleLog();

    loadWordPress();

    expect(takeModuleLog())->toBe([
        'plugin same registered from /plugins/same',
        'theme registered',
    ]);
});

it('registers again what was registered when WordPress was loaded before the recording started', function (): void {
    WordPressLoadRecorder::start();
    pollora_register(ModuleType::Theme);
    WordPressLoadRecorder::finish(alreadyLoaded: true);

    expect(takeModuleLog())->toBe(['theme registered', 'theme registered']);
});
