<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Cookie\CookieJar;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Pollora\Route\Infrastructure\Middleware\WordPressHeaders;
use Pollora\Route\Infrastructure\Models\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function (): void {
    $this->middleware = new WordPressHeaders;

    // Bind a config repository so config() helper works in unit tests
    $container = Container::getInstance();
    $container->instance('config', new Repository([
        'wordpress' => ['cache' => ['max_age' => 3600]],
    ]));
});

describe('framework header', function (): void {
    it('adds X-Powered-By Pollora header', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn (): null => null);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->get('X-Powered-By'))->toBe('Pollora');
    });

    it('wraps non-Symfony responses into SymfonyResponse', function (): void {
        $request = Request::create('/test');
        $request->setRouteResolver(fn (): null => null);

        $response = $this->middleware->handle($request, fn (): string => 'raw string');

        expect($response)->toBeInstanceOf(SymfonyResponse::class)
            ->and($response->getContent())->toBe('raw string');
    });
});

describe('WordPress header cleanup', function (): void {
    it('removes Cache-Control and Expires for non-WP routes with anonymous visitors', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, [
                'Content-Type' => 'text/html',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT',
            ])
        );

        expect($response->headers->has('Expires'))->toBeFalse();
    });

    it('preserves Content-Type during cleanup', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, [
                'Content-Type' => 'application/pdf',
            ])
        );

        expect($response->headers->get('Content-Type'))->toBe('application/pdf');
    });

    it('skips cleanup for routes with WordPress conditions but still removes Expires on cache', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('content', 200, [
            'Content-Type' => 'text/html',
            'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT',
        ]);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        // Cleanup is skipped (WP route), but Expires is removed by applyPublicCacheHeaders
        expect($response->headers->has('Expires'))->toBeFalse()
            ->and($response->headers->getCacheControlDirective('public'))->toBeTrue();
    });

    it('skips cleanup for authenticated users', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(true);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('content', 200, [
            'Content-Type' => 'text/html',
            'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT',
        ]);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->has('Expires'))->toBeTrue();
    });
});

describe('public cache application', function (): void {
    it('applies public cache to HTML responses for anonymous visitors', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('must-revalidate'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('max-age'))->toBe('3600');
    });

    it('skips cache when a plugin requested no-cache via DONOTCACHEPAGE', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        // DONOTCACHEPAGE cannot be undefined once declared, so the lookup is stubbed
        $middleware = new class extends WordPressHeaders
        {
            protected function isNocacheRequested(): bool
            {
                return true;
            }
        };

        $request = Request::create('/cart');
        $request->setRouteResolver(fn (): null => null);

        $response = $middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeNull();
    });

    it('skips cache for authenticated users', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn (): null => null);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeNull();
    });

    it('skips cache for JSON responses', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('{"data":true}', 200, ['Content-Type' => 'application/json'])
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeNull();
    });

    it('skips cache for redirect responses', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('', 302, ['Location' => '/other'])
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeNull();
    });

    it('skips cache for streamed responses', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): StreamedResponse => new StreamedResponse(fn (): int => print ('stream'), 200, ['Content-Type' => 'text/html'])
        );

        expect($response)->toBeInstanceOf(StreamedResponse::class)
            ->and($response->headers->getCacheControlDirective('public'))->toBeNull();
    });

    it('skips cache for empty responses (204)', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('', 204)
        );

        expect($response->headers->getCacheControlDirective('public'))->toBeNull();
    });
});

describe('explicit cache directive detection', function (): void {
    it('respects no-store directive', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html']);
        $inner->headers->addCacheControlDirective('no-store');

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->getCacheControlDirective('public'))->toBeNull()
            ->and($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    });

    it('respects explicit max-age directive', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html']);
        $inner->setMaxAge(300);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->getCacheControlDirective('max-age'))->toBe('300');
    });

    it('respects explicit s-maxage directive', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html']);
        $inner->setSharedMaxAge(600);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->getCacheControlDirective('s-maxage'))->toBe('600');
    });

    it('respects private with max-age combination', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html']);
        $inner->setPrivate();
        $inner->setMaxAge(300);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->getCacheControlDirective('public'))->toBeNull()
            ->and($response->headers->getCacheControlDirective('max-age'))->toBe('300');
    });

    it('ignores WordPress nocache on non-WP routes after cleanup', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        // Simulate WordPress nocache headers
        $inner = new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html']);
        $inner->headers->addCacheControlDirective('no-store');
        $inner->headers->addCacheControlDirective('no-cache');

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        // After cleanup, WordPress nocache is cleared and public cache is applied
        expect($response->headers->getCacheControlDirective('public'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('max-age'))->toBe('3600');
    });
});

describe('Expires header cleanup', function (): void {
    it('removes Expires header when applying public cache', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(true);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $inner = new SymfonyResponse('<html></html>', 200, [
            'Content-Type' => 'text/html',
            'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT',
        ]);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->headers->has('Expires'))->toBeFalse()
            ->and($response->headers->getCacheControlDirective('public'))->toBeTrue();
    });
});

describe('per-condition TTL', function (): void {
    it('uses condition-specific TTL when matching', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Brain\Monkey\Functions\when('is_front_page')->justReturn(true);

        $container = Container::getInstance();
        $container->instance('config', new Repository([
            'wordpress' => ['cache' => [
                'max_age' => 3600,
                'ttl' => ['is_front_page' => 600],
            ]],
        ]));

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('max-age'))->toBe('600');
    });

    it('falls back to global max_age when no condition matches', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Brain\Monkey\Functions\when('is_front_page')->justReturn(false);

        $container = Container::getInstance();
        $container->instance('config', new Repository([
            'wordpress' => ['cache' => [
                'max_age' => 3600,
                'ttl' => ['is_front_page' => 600],
            ]],
        ]));

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('max-age'))->toBe('3600');
    });

    it('uses first matching condition in order', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Brain\Monkey\Functions\when('is_front_page')->justReturn(true);
        Brain\Monkey\Functions\when('is_single')->justReturn(true);

        $container = Container::getInstance();
        $container->instance('config', new Repository([
            'wordpress' => ['cache' => [
                'max_age' => 3600,
                'ttl' => [
                    'is_front_page' => 600,
                    'is_single' => 7200,
                ],
            ]],
        ]));

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('max-age'))->toBe('600');
    });
});

describe('shared_max_age (s-maxage)', function (): void {
    it('adds s-maxage when configured', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $container = Container::getInstance();
        $container->instance('config', new Repository([
            'wordpress' => ['cache' => [
                'max_age' => 3600,
                'shared_max_age' => 86400,
            ]],
        ]));

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('s-maxage'))->toBe('86400')
            ->and($response->headers->getCacheControlDirective('max-age'))->toBe('3600');
    });

    it('does not add s-maxage when not configured', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $route = Mockery::mock(Route::class);
        $route->shouldReceive('hasCondition')->andReturn(false);

        $request = Request::create('/test');
        $request->setRouteResolver(fn () => $route);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('s-maxage'))->toBeNull();
    });
});

describe('responses marked private', function (): void {
    beforeEach(function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $this->request = Request::create('/product');
        $this->request->setRouteResolver(fn (): null => null);

        $this->handle = fn (array $headers = []): SymfonyResponse => $this->middleware->handle(
            $this->request,
            fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html'] + $headers)
        );
    });

    it('keeps a response public when nothing marks it private', function (): void {
        $asked = [];
        Brain\Monkey\Functions\when('apply_filters')->alias(function (string $hook, mixed ...$args) use (&$asked): mixed {
            $asked[] = [$hook, $args[0], $args[1] ?? null];

            return $args[0];
        });

        $headers = ($this->handle)()->headers;

        expect($headers->hasCacheControlDirective('public'))->toBeTrue()
            ->and($asked)->toContain(['pollora/route/private_response', false, $this->request]);
    });

    it('never sends a marked response as public', function (): void {
        Brain\Monkey\Functions\when('apply_filters')->justReturn(true);

        $headers = ($this->handle)()->headers;

        expect($headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($headers->hasCacheControlDirective('no-cache'))->toBeTrue()
            ->and($headers->hasCacheControlDirective('must-revalidate'))->toBeTrue()
            ->and($headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($headers->hasCacheControlDirective('max-age'))->toBeFalse();
    });

    it('wins over the public directives the application set', function (): void {
        Brain\Monkey\Functions\when('apply_filters')->justReturn(true);

        $headers = ($this->handle)([
            'Cache-Control' => 'public, max-age=600, s-maxage=3600',
            'Expires' => 'Wed, 11 Jan 2034 05:00:00 GMT',
            'CDN-Cache-Control' => 'max-age=3600',
            'Surrogate-Control' => 'max-age=3600',
        ])->headers;

        expect($headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($headers->hasCacheControlDirective('s-maxage'))->toBeFalse()
            ->and($headers->has('Expires'))->toBeFalse()
            ->and($headers->has('CDN-Cache-Control'))->toBeFalse()
            ->and($headers->has('Surrogate-Control'))->toBeFalse();
    });

    it('does not weaken a no-store response', function (): void {
        Brain\Monkey\Functions\when('apply_filters')->justReturn(true);

        $headers = ($this->handle)(['Cache-Control' => 'no-store'])->headers;

        expect($headers->hasCacheControlDirective('no-store'))->toBeTrue()
            ->and($headers->hasCacheControlDirective('private'))->toBeTrue();
    });

    it('keeps the no-store that WordPress sent with header()', function (): void {
        Brain\Monkey\Functions\when('apply_filters')->justReturn(true);
        $this->middleware = new class extends WordPressHeaders
        {
            protected function sentHeaders(): array
            {
                return ['Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private'];
            }
        };

        $headers = ($this->handle)()->headers;

        expect($headers->hasCacheControlDirective('no-store'))->toBeTrue()
            ->and($headers->hasCacheControlDirective('private'))->toBeTrue();
    });
});

describe('responses bound to their visitor', function (): void {
    beforeEach(function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $this->request = Request::create('/page');
        $this->request->setRouteResolver(fn (): null => null);

        $this->page = fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html']);

        $this->sending = fn (string ...$headers): WordPressHeaders => new class($headers) extends WordPressHeaders
        {
            public function __construct(private readonly array $headers) {}

            protected function sentHeaders(): array
            {
                return $this->headers;
            }
        };
    });

    afterEach(function (): void {
        Container::getInstance()->forgetInstance('cookie');
    });

    it('keeps out of shared caches a page for which PHP already holds a cookie', function (string $header): void {
        $response = ($this->sending)($header)->handle($this->request, $this->page);

        expect($response->headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    })->with([
        'setcookie()' => ['Set-Cookie: visitor=fake; path=/'],
        'any casing' => ['set-cookie: visitor=fake'],
    ]);

    it('keeps out of shared caches a page that carries a cookie', function (): void {
        $response = $this->middleware->handle($this->request, function (): Response {
            $inner = ($this->page)();
            $inner->headers->setCookie(new Cookie('visitor', 'fake'));

            return $inner;
        });

        expect($response->headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($response->headers->getCookies())->toHaveCount(1);
    });

    it('keeps out of shared caches a page whose request has a session, before its cookie is added', function (): void {
        $this->request->setLaravelSession(new Store('session', new ArraySessionHandler(1)));

        $response = $this->middleware->handle($this->request, $this->page);

        expect($response->headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse();
    });

    it('keeps out of shared caches a page with a cookie queued for later', function (): void {
        $jar = new CookieJar;
        $jar->queue('visitor', 'fake');
        Container::getInstance()->instance('cookie', $jar);

        $response = $this->middleware->handle($this->request, $this->page);

        expect($response->headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse();
    });

    it('adds no public directive beside a sent Cache-Control that forbids shared storage', function (string $header, bool $noStore): void {
        $response = ($this->sending)($header)->handle($this->request, $this->page);

        expect($response->headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('no-store'))->toBe($noStore);
    })->with([
        'the no-cache headers of WordPress' => ['Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private', true],
        'a PHP session' => ['Cache-Control: no-store, no-cache, must-revalidate', true],
        'private' => ['Cache-Control: private, max-age=60', false],
        'no-cache' => ['Cache-Control: no-cache', false],
    ]);

    it('stays public without a cookie, a session or such a header', function (): void {
        Container::getInstance()->instance('cookie', new CookieJar);

        $response = ($this->sending)('Cache-Control: max-age=600, must-revalidate', 'X-Pingback: https://example.test/xmlrpc.php')
            ->handle($this->request, $this->page);

        expect($response->headers->hasCacheControlDirective('public'))->toBeTrue();
    });

    it('leaves the directives the application set on its response', function (): void {
        $response = ($this->sending)('Set-Cookie: visitor=fake')->handle($this->request, function (): Response {
            $inner = ($this->page)();
            $inner->setPublic()->setMaxAge(60);

            return $inner;
        });

        expect($response->headers->hasCacheControlDirective('public'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('max-age'))->toBe('60');
    });
});

/**
 * A request answered by a WordPress route, with or without a condition.
 */
function headersRouteRequest(bool $hasCondition): Request
{
    $route = Mockery::mock(Route::class);
    $route->shouldReceive('hasCondition')->andReturn($hasCondition);

    $request = Request::create('/test');
    $request->setRouteResolver(fn () => $route);

    return $request;
}

describe('response conversion', function (): void {
    it('wraps a stringable response into a Symfony response with its text', function (): void {
        $request = Request::create('/test');
        $request->setRouteResolver(fn (): null => null);

        $view = new class implements Stringable
        {
            public function __toString(): string
            {
                return '<p>rendered view</p>';
            }
        };

        $response = $this->middleware->handle($request, fn (): Stringable => $view);

        expect($response->getContent())->toBe('<p>rendered view</p>');
    });
});

describe('cleanup of the no-cache headers WordPress sent', function (): void {
    it('drops them from a page that gets no public cache either', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $response = $this->middleware->handle(
            headersRouteRequest(false),
            fn (): Response => new SymfonyResponse('%PDF', 200, [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private',
                'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT',
            ])
        );

        expect($response->headers->has('Expires'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('no-store'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    });

    it('replaces a plain no-cache with the public directives on a page answered by a condition', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $response = $this->middleware->handle(
            headersRouteRequest(true),
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html', 'Cache-Control' => 'no-cache'])
        );

        expect($response->headers->get('Cache-Control'))->toBe('max-age=3600, must-revalidate, public');
    });
});

describe('content types given the public cache', function (): void {
    it('treats a response without a content type as HTML', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);

        $response = $this->middleware->handle(headersRouteRequest(false), fn (): Response => new SymfonyResponse('<html></html>'));

        expect($response->headers->hasCacheControlDirective('public'))->toBeTrue();
    });

    it('does not take a content type header without a value for HTML', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        $inner = new SymfonyResponse('<html></html>');
        $inner->headers->set('Content-Type', null);

        $response = $this->middleware->handle(headersRouteRequest(false), fn (): Response => $inner);

        expect($response->headers->hasCacheControlDirective('public'))->toBeFalse();
    });

    it('gives no public cache to a file download', function (): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        $file = tempnam(sys_get_temp_dir(), 'pollora-download');

        $response = $this->middleware->handle(
            headersRouteRequest(false),
            fn (): Response => new BinaryFileResponse($file)
        );
        unlink($file);

        expect($response->headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    });
});

describe('max-age values', function (): void {
    it('reads TTLs and the global max-age written as strings', function (array $cache, string $expected): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Brain\Monkey\Functions\when('is_front_page')->justReturn(true);
        Container::getInstance()->instance('config', new Repository(['wordpress' => ['cache' => $cache]]));

        $response = $this->middleware->handle(
            headersRouteRequest(false),
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->headers->getCacheControlDirective('max-age'))->toBe($expected);
    })->with([
        'a condition TTL' => [['ttl' => ['is_front_page' => '600']], '600'],
        'the global max-age' => [['max_age' => '7200'], '7200'],
        'no max-age configured' => [[], '3600'],
    ]);
});

describe('private cache directives', function (): void {
    it('sends private, no-cache and must-revalidate as plain directives', function (bool $noStore, string $expected): void {
        Brain\Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Brain\Monkey\Functions\when('apply_filters')->justReturn(1);

        $request = Request::create('/test');
        $request->setRouteResolver(fn (): null => null);

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html></html>', 200, ['Content-Type' => 'text/html'] + ($noStore ? ['Cache-Control' => 'no-store'] : []))
        );

        expect($response->headers->get('Cache-Control'))->toBe($expected);
    })->with([
        'without no-store' => [false, 'must-revalidate, no-cache, private'],
        'with no-store' => [true, 'must-revalidate, no-cache, no-store, private'],
    ]);
});
