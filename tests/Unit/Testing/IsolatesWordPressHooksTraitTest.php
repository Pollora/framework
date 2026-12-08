<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\Role\Role;
use Pollora\Schedule\Schedule;
use Pollora\Schedule\ScheduleEngine;
use Pollora\Schedule\Testing\ScheduleFake;
use Pollora\Testing\IsolatesWordPressHooks;
use Pollora\Testing\WordPressLoadRecorder;
use Tests\Support\Testing\ProbeHookCallbacksA;

require_once __DIR__.'/../../Support/Testing/wordpress-hooks.php';

beforeEach(function (): void {
    $this->globals = [$GLOBALS['wp_filter'] ?? null, $GLOBALS['wp_actions'] ?? null, $GLOBALS['wp_filters'] ?? null];
    $GLOBALS['wp_filter'] = $GLOBALS['wp_actions'] = $GLOBALS['wp_filters'] = [];
    WordPressLoadRecorder::forget();

    // The packages ask WordPress what is still hooked: give them functions that read and write the same globals
    $add = function (string $hook, mixed $callback, int $priority = 10, int $accepted = 1): bool {
        hookInto($hook, $callback, $priority);

        return true;
    };
    $has = function (string $hook, mixed $callback): int|false {
        foreach (($GLOBALS['wp_filter'][$hook] ?? null)?->callbacks ?? [] as $priority => $callbacks) {
            if (isset($callbacks[WP_Hook::id($callback)])) {
                return $priority;
            }
        }

        return false;
    };
    Functions\when('add_action')->alias($add);
    Functions\when('add_filter')->alias($add);
    Functions\when('has_action')->alias($has);
    Functions\when('has_filter')->alias($has);
    Functions\when('remove_filter')->alias(
        fn (string $hook, mixed $callback, int $priority = 10): bool => (bool) ($GLOBALS['wp_filter'][$hook] ?? null)?->remove_filter($hook, $callback, $priority),
    );

    // The facades of the packages keep their state for the process: start each test without any, and put it back
    $this->schedule = new ReflectionClass(Schedule::class);
    $this->engineBefore = $this->schedule->getStaticPropertyValue('engine');
    $this->schedule->setStaticPropertyValue('engine', new ScheduleEngine);
    Role::reset();

    // A test case, set up and torn down by hand
    $this->testCase = new class
    {
        use IsolatesWordPressHooks;

        public function setUp(): void
        {
            $this->setUpIsolatesWordPressHooks();
        }

        public function tearDown(): void
        {
            $this->tearDownIsolatesWordPressHooks();
        }
    };
});

afterEach(function (): void {
    [$GLOBALS['wp_filter'], $GLOBALS['wp_actions'], $GLOBALS['wp_filters']] = $this->globals;
    WordPressLoadRecorder::forget();
    $this->schedule->setStaticPropertyValue('engine', $this->engineBefore);
    Role::reset();
});

it('goes back to the hooks of the start of the test when no load was recorded', function (): void {
    hookInto('probe_before', 'strlen');
    $GLOBALS['wp_actions'] = ['init' => 1];

    $this->testCase->setUp();
    hookInto('probe_before', 'strrev');
    hookInto('probe_during', 'trim');
    $GLOBALS['wp_actions'] = ['init' => 2, 'probe_during' => 1];
    $this->testCase->tearDown();

    expect(hookedCallbacks())->toBe(['probe_before' => 1])
        ->and($GLOBALS['wp_actions'])->toBe(['init' => 1]);
});

it('changes nothing when torn down without having been set up, or torn down twice', function (): void {
    hookInto('probe_before', 'strlen');

    $this->testCase->tearDown();

    expect(hookedCallbacks())->toBe(['probe_before' => 1]);

    $this->testCase->setUp();
    $this->testCase->tearDown();
    hookInto('probe_after', 'trim');
    $this->testCase->tearDown();

    expect(hookedCallbacks())->toBe(['probe_before' => 1, 'probe_after' => 1]);
});

it('has pollora/roles hook its facade again, once', function (): void {
    $this->testCase->setUp();
    Role::make('probe_role', 'Probe role');
    $this->testCase->tearDown();

    $this->testCase->setUp();
    $this->testCase->tearDown();

    expect(hookedCallbacks())->toBe(['wp_roles_init' => 1, 'init' => 1, 'gettext_with_context_default' => 1]);
});

it('has pollora/schedule put the guard of the cron functions back, once', function (): void {
    $this->testCase->setUp();
    Schedule::engine()->selectDriver(new ScheduleFake, 'probe');
    $installed = hookedCallbacks();
    $this->testCase->tearDown();

    $this->testCase->setUp();
    $this->testCase->tearDown();

    expect($installed)->toHaveKeys(['pre_schedule_event', 'pre_get_ready_cron_jobs'])
        ->and(hookedCallbacks())->toBe($installed);
});

it('removes the handlers an application gave to the scheduler, which its next declaration attaches again', function (): void {
    $declare = function (): void {
        Schedule::engine()->attach('probe_string', 'probe_other_hook');
        Schedule::engine()->attach('probe_pair', [ProbeHookCallbacksA::class, 'run']);
        // A new closure each time, which may get the object id of the one just freed
        Schedule::engine()->attach('probe_closure', static fn (): null => null);
    };

    foreach (range(1, 3) as $application) {
        $this->testCase->setUp();
        $declare();

        expect(hookedCallbacks())->toBe(['probe_string' => 1, 'probe_pair' => 1, 'probe_closure' => 1]);

        $this->testCase->tearDown();

        expect(hookedCallbacks())->toBe([]);
    }
});

it('keeps a handler attached while WordPress loaded, and does not attach it twice', function (): void {
    WordPressLoadRecorder::start();
    Schedule::engine()->attach('probe_load', 'probe_other_hook');
    WordPressLoadRecorder::finish();

    $this->testCase->setUp();
    $this->testCase->tearDown();

    $this->testCase->setUp();
    Schedule::engine()->attach('probe_load', 'probe_other_hook');

    expect(hookedCallbacks())->toBe(['probe_load' => 1]);

    $this->testCase->tearDown();

    expect(hookedCallbacks())->toBe(['probe_load' => 1]);
});
