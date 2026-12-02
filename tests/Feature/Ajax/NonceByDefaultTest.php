<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\Ajax\Domain\Model\AjaxAction;
use Pollora\Ajax\Infrastructure\Providers\AjaxServiceProvider;
use Pollora\Ajax\Port\Out\AjaxActionRegistrarPort;

beforeEach(function (): void {
    // Hooks that behave: filters run by priority, and the callbacks of the actions are kept to be called
    $hooks = new ArrayObject(['filters' => [], 'actions' => []]);
    $this->hooks = $hooks;
    $this->refused = new ArrayObject;
    $refused = $this->refused;

    Functions\when('add_filter')->alias(function (string $tag, callable $callback, int $priority = 10) use ($hooks): bool {
        $filters = $hooks['filters'];
        $filters[$tag][$priority][] = $callback;
        $hooks['filters'] = $filters;

        return true;
    });
    Functions\when('apply_filters')->alias(function (string $tag, mixed $value, mixed ...$arguments) use ($hooks): mixed {
        $callbacks = $hooks['filters'][$tag] ?? [];
        ksort($callbacks);

        foreach (array_merge(...array_values($callbacks)) as $callback) {
            $value = $callback($value, ...$arguments);
        }

        return $value;
    });
    Functions\when('add_action')->alias(function (string $tag, callable $callback) use ($hooks): bool {
        $actions = $hooks['actions'];
        $actions[$tag] = $callback;
        $hooks['actions'] = $actions;

        return true;
    });

    // No request of these tests carries a nonce
    Functions\when('check_ajax_referer')->justReturn(false);
    Functions\when('wp_send_json_error')->alias(function (mixed $data, ?int $status = null) use ($refused): void {
        $refused->append($status);
    });
    Functions\when('wp_doing_ajax')->justReturn(true);
    Functions\when('_doing_it_wrong')->justReturn();

    $this->app->register(AjaxServiceProvider::class);

    // Registers an action as `Ajax::listen()` does, then sends it a request; says whether its callback ran
    $this->request = function (string $name, ?Closure $choose = null) use ($hooks): bool {
        $ran = false;
        $action = new AjaxAction($name, function () use (&$ran): void {
            $ran = true;
        });

        if ($choose instanceof Closure) {
            $choose($action);
        }

        $this->app->make(AjaxActionRegistrarPort::class)->register($action);
        $hooks['actions']['wp_ajax_'.$name]();

        return $ran;
    };
});

it('runs an action that did not choose without a nonce, unless the project asks for the check', function (): void {
    expect(($this->request)('save'))->toBeTrue()
        ->and($this->refused->getArrayCopy())->toBe([]);
});

it('refuses a request without a nonce when pollora.ajax.nonce_by_default is on', function (mixed $setting): void {
    config()->set('pollora.ajax.nonce_by_default', $setting);

    expect(($this->request)('save'))->toBeFalse()
        ->and($this->refused->getArrayCopy())->toBe([403]);
})->with([true, '1', 'true']);

it('reads a setting that says no as off', function (mixed $setting): void {
    config()->set('pollora.ajax.nonce_by_default', $setting);

    expect(($this->request)('save'))->toBeTrue();
})->with([false, '0', 'false', null]);

it('keeps what an action says about its own nonce, whatever the setting', function (): void {
    expect(($this->request)('verified', fn (AjaxAction $action): AjaxAction => $action->requireNonce()))->toBeFalse();

    config()->set('pollora.ajax.nonce_by_default', true);

    expect(($this->request)('open', fn (AjaxAction $action): AjaxAction => $action->withoutNonce()))->toBeTrue();
});

it('leaves the last word to a filter of the project', function (): void {
    add_filter('pollora/ajax/nonce_by_default', fn (bool $verify, string $name): bool => $name === 'save', 10, 2);

    expect(($this->request)('save'))->toBeFalse()
        ->and(($this->request)('other'))->toBeTrue();
});

it('answers the filter once, at priority 1, however many actions are declared', function (): void {
    ($this->request)('first');
    ($this->request)('second');

    $callbacks = $this->hooks['filters']['pollora/ajax/nonce_by_default'];

    expect(array_keys($callbacks))->toBe([1])
        ->and($callbacks[1])->toHaveCount(1);
});
