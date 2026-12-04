<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\Role\Infrastructure\Adapters\WordPressRoleInjector;
use Pollora\Role\Infrastructure\Adapters\WordPressRoleLabelTranslator;
use Pollora\Schedule\ScheduleEngine;
use Pollora\Schedule\Support\CronInterceptor;
use Pollora\Testing\OncePerProcessHooks;
use Pollora\Testing\WordPressHookState;
use Pollora\Testing\WordPressLoadRecorder;

require_once __DIR__.'/../../Support/Testing/wordpress-hooks.php';

beforeEach(function (): void {
    $this->globals = [$GLOBALS['wp_filter'] ?? null, $GLOBALS['wp_actions'] ?? null, $GLOBALS['wp_filters'] ?? null];
    $GLOBALS['wp_filter'] = $GLOBALS['wp_actions'] = $GLOBALS['wp_filters'] = [];
    WordPressLoadRecorder::forget();
});

afterEach(function (): void {
    [$GLOBALS['wp_filter'], $GLOBALS['wp_actions'], $GLOBALS['wp_filters']] = $this->globals;
    WordPressLoadRecorder::forget();
});

/**
 * A callback written as an array, the form the hooks under test tell apart from a closure.
 *
 * @return array{object|string, string}
 */
function pair(object|string $target, string $method): array
{
    return [$target, $method];
}

/**
 * The callbacks WordPress would run on a hook.
 *
 * @return list<mixed>
 */
function callbacksOf(string $name): array
{
    $found = [];

    foreach (($GLOBALS['wp_filter'][$name] ?? null)?->callbacks ?? [] as $callbacks) {
        array_push($found, ...array_column($callbacks, 'function'));
    }

    return $found;
}

/**
 * The callback the scheduling engine of pollora/schedule hooks for a handler.
 */
function attachedBy(ScheduleEngine $engine, string|Closure $handler): Closure
{
    $hooked = null;
    Functions\when('add_action')->alias(function (string $hook, Closure $callback) use (&$hooked): void {
        $hooked = $callback;
    });

    $engine->attach('probe_schedule', $handler);

    return $hooked;
}

it('puts the hooks and their counts back, with what was removed since', function (): void {
    hookInto('probe', 'strlen');
    $GLOBALS['wp_actions'] = ['init' => 1];
    $GLOBALS['wp_filters'] = ['the_title' => 2];
    $state = WordPressHookState::capture();

    $GLOBALS['wp_filter']['probe']->remove_filter('probe', 'strlen', 10);
    hookInto('later', 'strlen');
    $GLOBALS['wp_actions'] = ['init' => 4];
    $GLOBALS['wp_filters'] = [];

    $state->restore();

    expect(callbacksOf('probe'))->toBe(['strlen'])
        ->and(callbacksOf('later'))->toBe([])
        ->and($GLOBALS['wp_actions'])->toBe(['init' => 1])
        ->and($GLOBALS['wp_filters'])->toBe(['the_title' => 2]);
});

it('can be restored again after what was restored changed', function (): void {
    hookInto('probe', 'strlen');
    $state = WordPressHookState::capture();

    $state->restore();
    hookInto('probe', 'strrev');
    $state->restore();

    expect(callbacksOf('probe'))->toBe(['strlen']);
});

it('keeps only what the first load added', function (): void {
    hookInto('probe', 'strlen');
    // Hooked before plugin.php was included: still an array until the load
    $GLOBALS['wp_filter']['early'] = [10 => []];

    WordPressLoadRecorder::start();
    unset($GLOBALS['wp_filter']['early']);
    hookInto('probe', 'strrev');
    hookInto('loaded', 'trim');
    WordPressLoadRecorder::finish();

    WordPressLoadRecorder::start();
    hookInto('loaded', 'ltrim');
    WordPressLoadRecorder::finish();

    WordPressLoadRecorder::loaded()->restore();

    expect(callbacksOf('probe'))->toBe(['strrev'])
        ->and(callbacksOf('loaded'))->toBe(['trim']);
});

it('keeps everything when WordPress was loaded before the application', function (): void {
    hookInto('probe', 'strlen');

    WordPressLoadRecorder::start();
    WordPressLoadRecorder::finish(alreadyLoaded: true);
    $GLOBALS['wp_filter'] = [];
    WordPressLoadRecorder::loaded()->restore();

    expect(callbacksOf('probe'))->toBe(['strlen']);
});

it('records nothing without a start', function (): void {
    WordPressLoadRecorder::finish();

    expect(WordPressLoadRecorder::loaded())->toBeNull();
});

it('drops the callbacks bound to an object whose code is in a directory', function (): void {
    $here = new class
    {
        public function method(): void {}

        public function __invoke(): void {}

        public function closure(): Closure
        {
            return fn (): object => $this;
        }
    };
    $static = static fn (): null => null;

    hookInto('dropped', pair($here, 'method'));
    hookInto('dropped', $here);
    hookInto('dropped', $here->closure());
    hookInto('kept', $static);
    hookInto('kept', 'strlen');
    // A method that only __call() answers has no file
    hookInto('kept', pair(new ArrayObject, 'missing'));

    WordPressHookState::capture()->withoutObjectCallbacksFrom(__DIR__)->restore();

    expect(callbacksOf('dropped'))->toBe([])
        ->and(callbacksOf('kept'))->toHaveCount(3);

    hookInto('elsewhere', pair($here, 'method'));
    WordPressHookState::capture()->withoutObjectCallbacksFrom(__DIR__.'/elsewhere')->restore();

    expect(callbacksOf('elsewhere'))->toHaveCount(1);
});

it('adds the callbacks of another state a filter accepts, once', function (): void {
    hookInto('probe', 'DateTime::createFromFormat');
    hookInto('probe', pair(DateTime::class, 'getLastErrors'), 20);
    hookInto('probe', 'strlen');
    hookInto('probe', pair(new ArrayObject, 'count'));
    $other = WordPressHookState::capture();

    $GLOBALS['wp_filter'] = [];
    hookInto('probe', 'DateTime::createFromFormat');

    WordPressHookState::capture()->with($other, OncePerProcessHooks::isStaticMethod(...))->restore();

    expect(callbacksOf('probe'))->toBe(['DateTime::createFromFormat', pair(DateTime::class, 'getLastErrors')]);
});

it('knows what pollora/roles hooks once per process', function (): void {
    $injector = (new ReflectionClass(WordPressRoleInjector::class))->newInstanceWithoutConstructor();
    $translator = (new ReflectionClass(WordPressRoleLabelTranslator::class))->newInstanceWithoutConstructor();

    expect(OncePerProcessHooks::belongsToPackage(pair($injector, 'inject')))->toBeTrue()
        ->and(OncePerProcessHooks::belongsToPackage(pair($translator, 'translate')))->toBeTrue()
        // The registry of an application is hooked with closures
        ->and(OncePerProcessHooks::belongsToPackage($injector->inject(...)))->toBeFalse()
        ->and(OncePerProcessHooks::belongsToPackage(pair(new ArrayObject, 'count')))->toBeFalse()
        ->and(OncePerProcessHooks::belongsToPackage('strlen'))->toBeFalse()
        ->and(OncePerProcessHooks::belongsToPackage(static fn (): null => null))->toBeFalse();
});

it('keeps the handlers the scheduling engine will not attach again', function (): void {
    $engine = new ScheduleEngine;
    $interceptor = (new ReflectionClass(CronInterceptor::class))->newInstanceWithoutConstructor();
    $guard = Closure::bind(fn (): null => null, $interceptor, CronInterceptor::class);

    expect(OncePerProcessHooks::belongsToPackage(attachedBy($engine, 'probe_other_hook')))->toBeTrue()
        ->and(OncePerProcessHooks::belongsToPackage($engine->attach(...)))->toBeTrue()
        ->and(OncePerProcessHooks::belongsToPackage(pair($engine, 'attach')))->toBeTrue()
        ->and(OncePerProcessHooks::belongsToPackage($guard))->toBeTrue()
        ->and(OncePerProcessHooks::belongsToPackage(pair($interceptor, 'any')))->toBeTrue();
});

it('lets go of a closure given to the scheduling engine, without freeing its id', function (): void {
    $handler = fn (): null => null;
    $reference = WeakReference::create($handler);
    $callback = attachedBy(new ScheduleEngine, $handler);

    expect(OncePerProcessHooks::belongsToPackage($callback))->toBeFalse()
        ->and(OncePerProcessHooks::belongsToPackage($callback))->toBeFalse();

    unset($handler, $callback);

    expect($reference->get())->toBeInstanceOf(Closure::class);
});
