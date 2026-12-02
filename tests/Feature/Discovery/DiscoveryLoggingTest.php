<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Illuminate\Console\Application as ConsoleApplication;
use Pollora\Abilities\Application\Service\RegisterAbilityService;
use Pollora\Abilities\Domain\Contracts\AbilityHandler;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\Abilities\Domain\Schema\SchemaBuilder;
use Pollora\Ability\Infrastructure\Providers\AbilityServiceProvider;
use Pollora\Ability\Infrastructure\Services\AbilityDiscovery;
use Pollora\Application\Application\Services\ConsoleDetectionService;
use Pollora\Attributes\Ability;
use Pollora\Attributes\Schedule;
use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Discovery\Domain\Models\DiscoveryLocation;
use Pollora\PostType\Infrastructure\Providers\PostTypeServiceProvider;
use Pollora\PostType\Infrastructure\Services\PostTypeDiscovery;
use Pollora\Schedule\Infrastructure\Services\ScheduleDiscovery;
use Pollora\Schedule\SchedulerDiscoveryServiceProvider;
use Pollora\Schedule\SchedulerServiceProvider;
use Pollora\Taxonomy\Infrastructure\Providers\TaxonomyServiceProvider;
use Pollora\Taxonomy\Infrastructure\Services\TaxonomyDiscovery;
use Pollora\WpCli\Application\Services\WpCliService;
use Pollora\WpCli\Infrastructure\Providers\WpCliServiceProvider;
use Pollora\WpCli\Infrastructure\Services\WpCliDiscovery;
use Psr\Log\LoggerInterface;

#[Ability('logging/no-handler', description: 'Does not implement the handler', category: 'logging', label: 'No handler')]
final class LoggingAbilityWithoutHandlerFixture {}

#[Ability('logging/handled', description: 'Implements the handler', category: 'logging', label: 'Handled')]
final class LoggingAbilityFixture implements AbilityHandler
{
    public function schema(SchemaBuilder $schema): void {}

    public function authorize(Input $input): bool
    {
        return true;
    }

    public function handle(Input $input): mixed
    {
        return null;
    }
}

final class LoggingScheduleFixture
{
    #[Schedule('hourly', hook: 'logging_broken')]
    public function broken(): string
    {
        return 'broken';
    }

    #[Schedule('hourly', hook: 'logging_working')]
    public function working(): string
    {
        return 'working';
    }
}

// The application's logger, recording every error it is given
beforeEach(function (): void {
    $this->logged = new ArrayObject;
    $logged = $this->logged;

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')->andReturnUsing(function (string $message) use ($logged): void {
        $logged->append($message);
    });
    $this->logger = $logger;
    $this->app->instance(LoggerInterface::class, $logger);
});

// The console bootstrappers are static: keep the commands a provider registers out of the next test
afterEach(fn () => ConsoleApplication::forgetBootstrappers());

it('reports an ability the discovery cannot register, and queues the next one', function (): void {
    (new AbilityServiceProvider($this->app))->register();

    $discovery = $this->app->make(AbilityDiscovery::class);

    foreach ([LoggingAbilityWithoutHandlerFixture::class, LoggingAbilityFixture::class] as $class) {
        $discovery->getItems()->add(new DiscoveryLocation('Tests\\', __DIR__), [
            'class' => $class,
            'attribute' => (new ReflectionClass($class))->getAttributes(Ability::class)[0],
        ]);
    }

    $discovery->apply();

    $queued = array_map(
        fn (object $ability): string => $ability->name,
        $this->app->make(RegisterAbilityService::class)->pending(),
    );

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0])->toContain('"logging/no-handler" was not registered')
        ->and($queued)->toBe(['logging/handled']);
});

it('reports each post type and taxonomy the discovery cannot register', function (string $provider, string $service, string $kind): void {
    (new $provider($this->app))->register();

    $reflection = Mockery::mock(ReflectionCacheInterface::class);
    $reflection->shouldReceive('getClassReflection')->andThrow(new RuntimeException('cannot be reflected'));

    $discovery = $this->app->make($service);

    foreach (['Logging\\First', 'Logging\\Second'] as $class) {
        $discovery->getItems()->add(new DiscoveryLocation('Tests\\', __DIR__), [
            'class' => $class,
            'attribute' => null,
            'structure' => null,
            'reflection_cache' => $reflection,
        ]);
    }

    $discovery->apply();

    expect($this->logged->getArrayCopy())->toBe([
        sprintf('Failed to process %s for class Logging\\First', $kind),
        sprintf('Failed to process %s for class Logging\\Second', $kind),
    ]);
})->with([
    'post type' => [PostTypeServiceProvider::class, PostTypeDiscovery::class, 'PostType'],
    'taxonomy' => [TaxonomyServiceProvider::class, TaxonomyDiscovery::class, 'Taxonomy'],
]);

it('reports each WP-CLI command the discovery cannot register', function (): void {
    $detection = Mockery::mock(ConsoleDetectionService::class);
    $detection->shouldReceive('isConsole')->andReturn(false);
    (new WpCliServiceProvider($this->app, $detection))->register();

    $discovery = $this->app->make(WpCliDiscovery::class);

    foreach (['Logging\\FirstCommand', 'Logging\\SecondCommand'] as $class) {
        $discovery->getItems()->add(new DiscoveryLocation('Tests\\', __DIR__), ['class' => $class]);
    }

    $discovery->apply();

    expect($this->logged)->toHaveCount(2)
        ->and($this->logged[0])->toContain('Logging\\FirstCommand')
        ->and($this->logged[1])->toContain('Logging\\SecondCommand');
});

// WP_CLI::add_command() fails inside the service, which only runs under WP-CLI: what it was handed is checked
it('hands the WP-CLI service the logger of the application', function (): void {
    $detection = Mockery::mock(ConsoleDetectionService::class);
    $detection->shouldReceive('isConsole')->andReturn(false);
    (new WpCliServiceProvider($this->app, $detection))->register();

    $service = $this->app->make(WpCliService::class);

    expect((new ReflectionProperty(WpCliService::class, 'logger'))->getValue($service))->toBe($this->logger);
});

it('reports a scheduled method the discovery cannot register, and hooks the next one', function (string $provider): void {
    $hooked = new ArrayObject;
    Functions\when('add_action')->alias(function (string $hook) use ($hooked): bool {
        if ($hook === 'logging_broken') {
            throw new RuntimeException('WordPress refused '.$hook);
        }

        $hooked->append($hook);

        return true;
    });
    // `init` has not run: the event is placed later, so no cron store is needed here
    Functions\when('did_action')->justReturn(0);
    (new $provider($this->app))->register();

    $discovery = $this->app->make(ScheduleDiscovery::class);

    foreach (['broken', 'working'] as $method) {
        $reflection = new ReflectionMethod(LoggingScheduleFixture::class, $method);
        $discovery->getItems()->add(new DiscoveryLocation('Tests\\', __DIR__), [
            'class' => LoggingScheduleFixture::class,
            'method' => $method,
            'attribute' => $reflection->getAttributes(Schedule::class)[0],
            'reflection_method' => $reflection,
        ]);
    }

    $discovery->apply();

    expect($this->logged->getArrayCopy())->toBe(['Failed to register Schedule from method LoggingScheduleFixture::broken'])
        ->and($hooked->getArrayCopy())->toContain('logging_working');
})->with([
    'the scheduler' => [SchedulerServiceProvider::class],
    'the discovery-only provider' => [SchedulerDiscoveryServiceProvider::class],
]);
