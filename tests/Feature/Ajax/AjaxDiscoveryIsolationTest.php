<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\Ajax\Application\Service\RegisterAjaxActionService;
use Pollora\Ajax\Domain\Model\AjaxAccess;
use Pollora\Ajax\Domain\Model\AjaxAction;
use Pollora\Ajax\Factory\AjaxFactory;
use Pollora\Ajax\Infrastructure\Providers\AjaxServiceProvider;
use Pollora\Ajax\Infrastructure\Services\AjaxDiscovery;
use Pollora\Attributes\Ajax;
use Pollora\Discovery\Domain\Models\DiscoveryLocation;
use Psr\Log\LoggerInterface;

final class AjaxIsolationFixture
{
    public static int $restrictedRuns = 0;

    #[Ajax('isolation_first')]
    public function first(): string
    {
        return 'first';
    }

    #[Ajax('isolation_restricted', AjaxAccess::ALL, nonce: true, capability: 'manage_options')]
    public function restricted(): void
    {
        self::$restrictedRuns++;
    }

    #[Ajax('isolation_last')]
    public function last(): string
    {
        return 'last';
    }
}

beforeEach(function (): void {
    AjaxIsolationFixture::$restrictedRuns = 0;

    // Every callback WordPress was given, by hook; the hooks listed in `broken` refuse theirs
    $hooks = new ArrayObject(['actions' => [], 'broken' => []]);
    $this->hooks = $hooks;
    $this->statuses = new ArrayObject;
    $statuses = $this->statuses;
    $this->logged = new ArrayObject;
    $logged = $this->logged;

    Functions\when('add_filter')->justReturn(true);
    Functions\when('apply_filters')->returnArg(2);
    Functions\when('add_action')->alias(function (string $tag, callable $callback) use ($hooks): bool {
        if (in_array($tag, $hooks['broken'], true)) {
            throw new RuntimeException('WordPress refused '.$tag);
        }

        $actions = $hooks['actions'];
        $actions[$tag][] = $callback;
        $hooks['actions'] = $actions;

        return true;
    });
    Functions\when('wp_doing_ajax')->justReturn(true);
    Functions\when('_doing_it_wrong')->justReturn();
    Functions\when('wp_send_json_error')->alias(function (mixed $data, ?int $status = null) use ($statuses): void {
        $statuses->append($status);
    });

    $this->app->register(AjaxServiceProvider::class);
    // What booting the provider hooks (the ajaxurl script) is not what these tests look at
    $hooks['actions'] = [];

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')->andReturnUsing(function (string $message) use ($logged): void {
        $logged->append($message);
    });

    // Applies the actions of the given fixture methods, in that order
    $this->discover = function (array $methods, ?AjaxFactory $factory = null) use ($logger): AjaxDiscovery {
        $discovery = new AjaxDiscovery($factory ?? $this->app->make('wp.ajax'), $logger);

        foreach ($methods as $method) {
            $discovery->getItems()->add(new DiscoveryLocation('Tests\\', __DIR__), [
                'class' => AjaxIsolationFixture::class,
                'method' => $method,
                'attribute' => (new ReflectionMethod(AjaxIsolationFixture::class, $method))->getAttributes(Ajax::class)[0],
            ]);
        }

        return $discovery;
    };
});

it('logs a registration that fails against the action it belongs to', function (): void {
    $this->hooks['broken'] = ['wp_ajax_isolation_first'];

    ($this->discover)(['first', 'restricted'])->apply();

    expect($this->logged->getArrayCopy())->toBe([
        'Failed to register Ajax action "isolation_first" from AjaxIsolationFixture::first: WordPress refused wp_ajax_isolation_first',
    ]);
});

it('hooks the action that follows a failed one once, with everything its attribute declares', function (): void {
    $this->hooks['broken'] = ['wp_ajax_isolation_first'];
    Functions\when('check_ajax_referer')->justReturn(true);
    Functions\when('is_user_logged_in')->justReturn(true);
    Functions\when('current_user_can')->justReturn(false);

    ($this->discover)(['first', 'restricted'])->apply();

    $actions = $this->hooks['actions'];

    expect(array_keys($actions))->toBe(['wp_ajax_isolation_restricted', 'wp_ajax_nopriv_isolation_restricted'])
        ->and($actions['wp_ajax_isolation_restricted'])->toHaveCount(1);

    $actions['wp_ajax_isolation_restricted'][0]();

    // A user without manage_options is refused
    expect(AjaxIsolationFixture::$restrictedRuns)->toBe(0)
        ->and($this->statuses->getArrayCopy())->toBe([403]);
});

it('keeps the failure of the last action inside apply()', function (): void {
    $this->hooks['broken'] = ['wp_ajax_isolation_last'];

    ($this->discover)(['first', 'last'])->apply();

    expect(array_keys($this->hooks['actions']))->toBe(['wp_ajax_isolation_first'])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0])->toContain('"isolation_last"');
});

it('hooks nowhere an action it could not finish configuring', function (): void {
    // A factory whose actions refuse the capability, once access and nonce have been set
    $factory = new class($this->app->make(RegisterAjaxActionService::class)) extends AjaxFactory
    {
        public function __construct(private readonly RegisterAjaxActionService $service)
        {
            parent::__construct($service);
        }

        public function listen(string $action, callable|string $callback): AjaxAction
        {
            return new class($action, $callback, $this->service) extends AjaxAction
            {
                public function requireCapability(string $capability): static
                {
                    throw new RuntimeException('the capability cannot be required');
                }
            };
        }
    };

    ($this->discover)(['restricted', 'first', 'last'], $factory)->apply();

    expect(array_keys($this->hooks['actions']))->toBe(['wp_ajax_isolation_first', 'wp_ajax_isolation_last'])
        ->and($this->logged->getArrayCopy())->toBe([
            'Failed to register Ajax action "isolation_restricted" from AjaxIsolationFixture::restricted: the capability cannot be required',
        ]);
});
