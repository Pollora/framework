<?php

declare(strict_types=1);

use Pollora\Testing\IsolatesWordPressHooks;
use Pollora\Testing\WordPressLoadRecorder;

require_once __DIR__.'/../../Support/Testing/wordpress-hooks.php';

beforeEach(function (): void {
    $this->globals = [$GLOBALS['wp_filter'] ?? null, $GLOBALS['wp_actions'] ?? null, $GLOBALS['wp_filters'] ?? null];
    $GLOBALS['wp_filter'] = $GLOBALS['wp_actions'] = $GLOBALS['wp_filters'] = [];
    WordPressLoadRecorder::forget();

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
