<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Mockery as m;
use Pollora\Route\Application\UseCases\BindWordPressParametersUseCase;
use Pollora\Route\Domain\Contracts\WordPressTypeResolverInterface;
use Pollora\Route\Infrastructure\Models\Route;
use Psr\Log\LoggerInterface;

beforeEach(function (): void {
    if (! class_exists('WP_Post')) {
        eval('namespace { class WP_Post { public int $ID = 1; public function __construct($post = null) {} } }');
    }

    $this->typeResolver = m::mock(WordPressTypeResolverInterface::class);
    $this->useCase = new BindWordPressParametersUseCase($this->typeResolver);
});

describe('BindWordPressParametersUseCase parameter kinds', function (): void {
    it('only asks WordPress for parameters that carry a single class type', function (): void {
        $post = new WP_Post;
        $this->typeResolver->shouldReceive('resolve')->once()->with('WP_Post')->andReturn($post);

        $route = new Route(['GET'], '/post', fn (WP_Post $post, int $page, $untyped, WP_Post|WP_Term|null $either): string => 'show');
        $route->bind(Request::create('/post'));

        $this->useCase->execute($route);

        expect($route->parameter('post'))->toBe($post)
            ->and($route->parameter('page'))->toBeNull()
            ->and($route->parameter('untyped'))->toBeNull()
            ->and($route->parameter('either'))->toBeNull();
    });

    it('leaves a parameter unbound when WordPress has no such object for this request', function (): void {
        $this->typeResolver->shouldReceive('resolve')->with('WP_Post')->andReturnNull();

        $route = new Route(['GET'], '/post', fn (WP_Post $post): string => 'show');
        $route->bind(Request::create('/post'));

        $this->useCase->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });

    it('does not fail, nor log, when something goes wrong and there is no logger', function (): void {
        $this->typeResolver->shouldReceive('resolve')->andThrow(new RuntimeException('WP not loaded'));

        $route = new Route(['GET'], '/post', fn (WP_Post $post): string => 'show');
        $route->bind(Request::create('/post'));

        $this->useCase->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });
});

final class RouteActionsWithPost
{
    public function show(WP_Post $post): string
    {
        return 'show '.$post::class;
    }

    public static function __callStatic(string $name, array $arguments): string
    {
        return 'magic';
    }
}

describe('BindWordPressParametersUseCase callable kinds', function (): void {
    it('reads the parameters of a [class, method] callable', function (): void {
        $post = new WP_Post;
        $this->typeResolver->shouldReceive('resolve')->once()->with('WP_Post')->andReturn($post);

        $route = new Route(['GET'], '/post', fn (): string => 'x');
        $route->bind(Request::create('/post'));
        $route->setAction([...$route->getAction(), 'uses' => [new RouteActionsWithPost, 'show']]);

        $this->useCase->execute($route);

        expect($route->parameter('post'))->toBe($post);
    });

    it('asks WordPress for nothing when the callable cannot be read (a plain function name)', function (): void {
        $this->typeResolver->shouldNotReceive('resolve');
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');

        $route = new Route(['GET'], '/post', fn (): string => 'x');
        $route->bind(Request::create('/post'));
        $route->setAction([...$route->getAction(), 'uses' => 'strtoupper']);

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });

    it('logs and binds nothing for a callable PHP accepts through __callStatic but has no method behind', function (): void {
        $this->typeResolver->shouldNotReceive('resolve');
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('Failed to get callable reflection', m::on(
            fn (array $context): bool => $context['exception'] instanceof ReflectionException && $context['callable'] === [RouteActionsWithPost::class, 'ghost']
        ));

        $route = new Route(['GET'], '/post', fn (): string => 'x');
        $route->bind(Request::create('/post'));
        $route->setAction([...$route->getAction(), 'uses' => [RouteActionsWithPost::class, 'ghost']]);

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });

    it('asks WordPress for nothing, and logs nothing, for a static method named as a string', function (): void {
        $this->typeResolver->shouldNotReceive('resolve');
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');

        $route = new Route(['GET'], '/post', fn (): string => 'x');
        $route->bind(Request::create('/post'));
        $route->setAction([...$route->getAction(), 'uses' => RouteActionsWithPost::class.'::anything']);

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });

    it('logs nothing for a controller action PHP cannot call', function (): void {
        $this->typeResolver->shouldNotReceive('resolve');
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');

        $route = new Route(['GET'], '/post', fn (): string => 'x');
        $route->bind(Request::create('/post'));
        $route->setAction([...$route->getAction(), 'uses' => 'App\\Missing\\Controller@show']);

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });
});

describe('BindWordPressParametersUseCase parameter order', function (): void {
    it('still binds a WordPress object that follows a parameter it skips', function (Closure $action): void {
        $post = new WP_Post;
        $this->typeResolver->shouldReceive('resolve')->once()->with('WP_Post')->andReturn($post);
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');

        $route = new Route(['GET'], '/post', $action);
        $route->bind(Request::create('/post'));

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBe($post);
    })->with([
        'an untyped parameter' => [fn ($untyped, WP_Post $post): string => 'show'],
        'a union type' => [fn (WP_Post|WP_Term|null $either, WP_Post $post): string => 'show'],
        'a builtin type' => [fn (int $page, WP_Post $post): string => 'show'],
    ]);

    it('logs the failure with the exception and the route URI', function (): void {
        $failure = new RuntimeException('WP not loaded');
        $this->typeResolver->shouldReceive('resolve')->andThrow($failure);
        $logger = m::mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('Failed to bind WordPress parameters', ['exception' => $failure, 'route_uri' => 'post']);

        $route = new Route(['GET'], '/post', fn (WP_Post $post): string => 'show');
        $route->bind(Request::create('/post'));

        (new BindWordPressParametersUseCase($this->typeResolver, $logger))->execute($route);

        expect($route->parameter('post'))->toBeNull();
    });
});
