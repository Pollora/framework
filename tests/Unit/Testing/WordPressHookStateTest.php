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
use Tests\Support\Testing\ProbeHookCallbacksA;
use Tests\Support\Testing\ProbeHookCallbacksB;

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

    // The stub must not keep the callback, or a test of what frees it learns nothing
    $callback = $hooked;
    $hooked = null;

    return $callback;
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

/**
 * Hooks a callback, then the same registration again from a new one, and tells whether the first survives
 * `removeRegisteredAgain()`.
 */
function survivesBeingRegisteredAgain(mixed $old, mixed $new): bool
{
    $GLOBALS['wp_filter'] = [];
    hookInto('probe', $old);
    $state = WordPressHookState::capture();
    hookInto('probe', $new);

    $state->removeRegisteredAgain($state);

    return in_array($old, callbacksOf('probe'), true);
}

it('knows a callback registered again by its object class and method', function (): void {
    $a = new ProbeHookCallbacksA;

    expect(survivesBeingRegisteredAgain(pair($a, 'run'), [new ProbeHookCallbacksA, 'run']))->toBeFalse()
        // Another class running the same method name, or the same class running another method, is other code
        ->and(survivesBeingRegisteredAgain(pair($a, 'run'), [new ProbeHookCallbacksB, 'run']))->toBeTrue()
        ->and(survivesBeingRegisteredAgain(pair($a, 'run'), [new ProbeHookCallbacksA, 'other']))->toBeTrue();
});

it('knows a closure registered again by the code it runs and the object it is bound to', function (): void {
    $a = new ProbeHookCallbacksA;

    expect(survivesBeingRegisteredAgain($a->closure(), (new ProbeHookCallbacksA)->closure()))->toBeFalse()
        // The same code of a parent class, run for another class
        ->and(survivesBeingRegisteredAgain($a->closure(), (new ProbeHookCallbacksB)->closure()))->toBeTrue()
        // Other closures of the same object
        ->and(survivesBeingRegisteredAgain($a->closure(), fn (): null => null))->toBeTrue()
        ->and(survivesBeingRegisteredAgain($a->closure(), $a->run(...)))->toBeTrue()
        // Closures of a function, bound to no object: only the name tells them apart
        ->and(survivesBeingRegisteredAgain(strlen(...), strrev(...)))->toBeTrue()
        ->and(survivesBeingRegisteredAgain($a->run(...), (new ProbeHookCallbacksA)->run(...)))->toBeFalse();
});

it('tells closures of two places of the code apart, though neither is bound to an object', function (): void {
    $first = static fn (): null => null;
    $second = static fn (): null => null;

    expect(survivesBeingRegisteredAgain($first, $second))->toBeTrue();
});

it('knows an invokable object registered again', function (): void {
    $first = new class
    {
        public function __invoke(): void {}
    };
    $second = clone $first;

    expect(survivesBeingRegisteredAgain($first, $second))->toBeFalse();
});

it('never unhooks what has no object, whatever was registered again', function (): void {
    expect(survivesBeingRegisteredAgain('strrev', 'strlen'))->toBeTrue()
        ->and(survivesBeingRegisteredAgain(pair(ProbeHookCallbacksA::class, 'staticRun'), 'strlen'))->toBeTrue()
        ->and(survivesBeingRegisteredAgain('strrev', [new ProbeHookCallbacksA, 'run']))->toBeTrue();
});

it('keeps the callbacks that were hooked after the state, whatever hooked them', function (): void {
    $since = WordPressHookState::capture();
    hookInto('probe', [new ProbeHookCallbacksA, 'run']);

    WordPressHookState::capture()->removeRegisteredAgain($since);

    expect(callbacksOf('probe'))->toHaveCount(1);
});

it('does not mind a hook the application no longer has when unhooking what was registered again', function (): void {
    hookInto('probe', [new ProbeHookCallbacksA, 'run']);
    $state = WordPressHookState::capture();
    $GLOBALS['wp_filter'] = [];

    $state->removeRegisteredAgain(WordPressHookState::capture());

    expect(callbacksOf('probe'))->toBe([]);
});

it('drops the callbacks of a directory by whole path, and keeps static methods and plain functions', function (): void {
    $support = dirname(__DIR__, 2).'/Support/Testing';
    hookInto('probe', [new ProbeHookCallbacksA, 'run']);
    hookInto('probe', pair(ProbeHookCallbacksA::class, 'staticRun'));
    $state = WordPressHookState::capture();

    // Not the directory, though its name starts like it
    $state->withoutObjectCallbacksFrom(dirname($support).'/Support/Test')->restore();
    expect(callbacksOf('probe'))->toHaveCount(2);

    foreach ([$support, $support.'/', $support.'//'] as $directory) {
        $state->withoutObjectCallbacksFrom($directory)->restore();

        expect(callbacksOf('probe'))->toBe([pair(ProbeHookCallbacksA::class, 'staticRun')]);
    }
});

it('adds every accepted callback of another state, whatever precedes it at its priority', function (): void {
    hookInto('probe', 'strlen');
    hookInto('probe', 'DateTime::createFromFormat');
    hookInto('probe', 'strrev', 20);
    $other = WordPressHookState::capture();
    $GLOBALS['wp_filter'] = [];
    hookInto('probe', 'trim');
    hookInto('probe', 'strrev', 20);

    WordPressHookState::capture()->with($other, OncePerProcessHooks::isStaticMethod(...))->restore();

    expect(callbacksOf('probe'))->toBe(['trim', 'DateTime::createFromFormat', 'strrev']);
});

it('runs the callbacks an action gained since the state, once, with their argument, and keeps what they hooked', function (): void {
    $ran = [];
    $during = null;
    hookInto('probe_action', function () use (&$ran): void {
        $ran[] = 'old';
    });
    $state = WordPressHookState::capture();
    $hook = $GLOBALS['wp_filter']['probe_action'];
    $GLOBALS['wp_current_filter'] = ['outer'];
    $GLOBALS['wp_actions'] = ['probe_action' => 3];

    hookInto('probe_action', function (string $argument) use (&$ran, &$during): void {
        $ran[] = 'new:'.$argument;
        $during = $GLOBALS['wp_current_filter'];
        // Hooked from the action it runs in: this is the hook the callback runs from
        hookInto('probe_action', 'strlen', 20);
    }, 15);

    $state->runCallbacksAddedTo('probe_action');

    expect($ran)->toBe(['new:'])
        ->and($during)->toBe(['outer', 'probe_action'])
        ->and($GLOBALS['wp_current_filter'])->toBe(['outer'])
        ->and($GLOBALS['wp_actions'])->toBe(['probe_action' => 3])
        ->and($GLOBALS['wp_filter']['probe_action'])->toBe($hook)
        ->and(hookedCallbacks())->toBe(['probe_action' => 3])
        ->and(callbacksOf('probe_action')[2])->toBe('strlen');
});

it('runs nothing for an action without callbacks, or without new ones', function (): void {
    $ran = 0;
    hookInto('probe_action', function () use (&$ran): void {
        $ran++;
    });
    $state = WordPressHookState::capture();
    $GLOBALS['wp_current_filter'] = ['outer'];

    $state->runCallbacksAddedTo('probe_action');
    $state->runCallbacksAddedTo('probe_unhooked');

    expect($ran)->toBe(0)
        ->and($GLOBALS['wp_current_filter'])->toBe(['outer'])
        ->and(array_keys($GLOBALS['wp_filter']))->toBe(['probe_action']);
});

it('puts the current filter back when a callback it runs fails', function (): void {
    $state = WordPressHookState::capture();
    hookInto('probe_action', static function (): void {
        throw new RuntimeException('probe');
    });
    $GLOBALS['wp_current_filter'] = ['outer'];

    expect(fn () => $state->runCallbacksAddedTo('probe_action'))->toThrow(RuntimeException::class)
        ->and($GLOBALS['wp_current_filter'])->toBe(['outer']);
});

it('tells a static method from the other callbacks', function (): void {
    expect(OncePerProcessHooks::isStaticMethod('Some\\Class::method'))->toBeTrue()
        ->and(OncePerProcessHooks::isStaticMethod('strlen'))->toBeFalse()
        ->and(OncePerProcessHooks::isStaticMethod(pair(ProbeHookCallbacksA::class, 'staticRun')))->toBeTrue()
        ->and(OncePerProcessHooks::isStaticMethod([new ProbeHookCallbacksA, 'run']))->toBeFalse()
        ->and(OncePerProcessHooks::isStaticMethod([]))->toBeFalse()
        ->and(OncePerProcessHooks::isStaticMethod(static fn (): null => null))->toBeFalse();
});

it('does not take an invokable object for a callback of a package', function (): void {
    $invokable = new class
    {
        public function __invoke(): void {}
    };

    expect(OncePerProcessHooks::belongsToPackage($invokable))->toBeFalse();
});
