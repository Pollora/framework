<?php

declare(strict_types=1);

use Pollora\Testing\WordPressLoadRecorder;
use Tests\Support\Testing\ModuleLoadingServiceProvider;

require_once __DIR__.'/wordpress-hooks.php';

/**
 * Starts the tests of a file on a process that has not loaded WordPress yet.
 */
function beforeLoadingModules(): void
{
    $GLOBALS['probe_globals'] = [$GLOBALS['wp_filter'] ?? null, $GLOBALS['wp_actions'] ?? null, $GLOBALS['wp_filters'] ?? null];
    $GLOBALS['wp_filter'] = $GLOBALS['wp_actions'] = $GLOBALS['wp_filters'] = [];
    ModuleLoadingServiceProvider::reset();
    WordPressLoadRecorder::forget();
}

function afterLoadingModules(): void
{
    [$GLOBALS['wp_filter'], $GLOBALS['wp_actions'], $GLOBALS['wp_filters']] = $GLOBALS['probe_globals'];
    unset($GLOBALS['probe_globals']);
    ModuleLoadingServiceProvider::reset();
    WordPressLoadRecorder::forget();
}

/**
 * @return list<string> what was registered and run since the last call
 */
function takeModuleLog(): array
{
    $log = ModuleLoadingServiceProvider::$log;
    ModuleLoadingServiceProvider::$log = [];

    return $log;
}
