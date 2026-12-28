<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\RouteCollection;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Pollora\Route\Infrastructure\Providers\RouteServiceProvider;
use Pollora\Route\Infrastructure\Services\WordPressRoutingService;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Laravel's own session and cookies on a WordPress network (issue #270).
 *
 * The three hosts of the documented example: the main host of a subdomain
 * network, one of its sub-sites and a site mapped to another domain. Requests
 * go through the real session, cookie and CSRF middleware of a `Route::wp()`
 * route; WordPress itself is not loaded, so these tests say nothing about the
 * WordPress sign-in cookies, only about what Pollora leaves to Laravel.
 *
 * A tiny cookie jar plays the browser: a cookie is kept for the host that set
 * it, and for the other hosts of its `Domain` attribute only when that attribute
 * covers the host that set it (RFC 6265, section 5.3, step 6).
 */
beforeEach(function (): void {
    Brain\Monkey\Functions\when('is_front_page')->justReturn(true);

    config([
        'database.default' => 'testing',
        'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'session.driver' => 'database',
        'session.connection' => 'testing',
        'session.domain' => null,
        'session.secure' => true,
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
    ]);

    Schema::connection('testing')->create('sessions', function ($table): void {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable()->index();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity')->index();
    });

    $routing = Mockery::mock(WordPressRoutingService::class);
    $routing->shouldReceive('resolveCondition')->andReturnArg(0);
    $this->app->instance(WordPressRoutingService::class, $routing);

    $provider = new RouteServiceProvider($this->app);
    $provider->register();
    (new ReflectionMethod($provider, 'registerWpMatchMacro'))->invoke($provider);
    (new ReflectionMethod($provider, 'registerWpMacro'))->invoke($provider);

    $this->app['router']->middlewareGroup('web', [
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ]);

    // Only the session stack is under test: the WordPress middleware needs a loaded WordPress.
    Route::middleware('web')->group(fn () => Route::wp('is_front_page', fn (): string => session()->token().'|'.session()->increment('hits'))
        ->withoutMiddleware(RouteServiceProvider::WORDPRESS_MIDDLEWARE));

    // Laravel skips CSRF verification in the testing environment: the 419 cases need the real check.
    $this->app->instance('env', 'local');

    browserJar(reset: true);
});

/**
 * The cookies the simulated browser holds.
 *
 * @return array<string, array{cookie: Cookie, origin: string}>
 */
function &browserJar(bool $reset = false): array
{
    static $jar = [];

    if ($reset) {
        $jar = [];
    }

    return $jar;
}

/** Whether the browser keeps a cookie that a response of `$host` sets. */
function jarAccepts(Cookie $cookie, string $host): bool
{
    $domain = $cookie->getDomain();

    return $domain === null || jarDomainCovers(ltrim($domain, '.'), $host);
}

function jarDomainCovers(string $domain, string $host): bool
{
    return $host === $domain || str_ends_with($host, '.'.$domain);
}

/**
 * Sends one request as a browser would, then keeps the cookies the browser accepts.
 *
 * @param  array<string, string>  $parameters
 */
function networkRequest(string $method, string $host, array $parameters = []): TestResponse
{
    $cookies = [];

    foreach (browserJar() as $entry) {
        $domain = $entry['cookie']->getDomain();
        $sent = $domain === null ? $entry['origin'] === $host : jarDomainCovers(ltrim($domain, '.'), $host);

        if ($sent) {
            $cookies[$entry['cookie']->getName()] = (string) $entry['cookie']->getValue();
        }
    }

    // A browser request reaches a fresh process: drop the session store the previous request left in memory.
    resolve('session')->forgetDrivers();

    $response = test()->call($method, 'https://'.$host.'/', $parameters, $cookies);

    foreach ($response->baseResponse->headers->getCookies() as $cookie) {
        if (jarAccepts($cookie, $host)) {
            $jar = &browserJar();
            $jar[$cookie->getName().'|'.($cookie->getDomain() ?? $host)] = ['cookie' => $cookie, 'origin' => $host];
        }
    }

    return $response;
}

/** The Laravel session cookie of a response. */
function sessionCookie(TestResponse $response): Cookie
{
    $name = config('session.cookie');

    foreach ($response->baseResponse->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return $cookie;
        }
    }

    throw new LogicException('The response sets no session cookie.');
}

/** @return array{string, int} The CSRF token and the hit counter the route printed */
function tokenAndHits(TestResponse $response): array
{
    [$token, $hits] = explode('|', $response->getContent());

    return [$token, (int) $hits];
}

dataset('network hosts', [
    'main host' => ['network.test'],
    'subdomain' => ['blue.network.test'],
    'mapped domain' => ['orange.test'],
]);

describe('Laravel session on a network with the default configuration', function (): void {
    it('sets a host-only, secure, http-only Lax session cookie on every host', function (string $host): void {
        $cookie = sessionCookie(networkRequest('GET', $host));

        expect($cookie->getDomain())->toBeNull()
            ->and($cookie->getPath())->toBe('/')
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('lax');
    })->with('network hosts');

    it('sets the XSRF cookie with the same attributes', function (string $host): void {
        $response = networkRequest('GET', $host);

        $xsrf = collect($response->baseResponse->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === 'XSRF-TOKEN');

        expect($xsrf)->toBeInstanceOf(Cookie::class)
            ->and($xsrf->getDomain())->toBeNull()
            ->and($xsrf->isSecure())->toBeTrue()
            ->and($xsrf->getSameSite())->toBe('lax');
    })->with('network hosts');

    it('keeps one session per host across requests', function (string $host): void {
        [, $first] = tokenAndHits(networkRequest('GET', $host));
        [, $second] = tokenAndHits(networkRequest('GET', $host));

        expect($first)->toBe(1)->and($second)->toBe(2);
    })->with('network hosts');

    it('does not carry a session from one host to another', function (): void {
        networkRequest('GET', 'blue.network.test');
        networkRequest('GET', 'blue.network.test');

        [$mainToken, $mainHits] = tokenAndHits(networkRequest('GET', 'network.test'));
        [$mappedToken, $mappedHits] = tokenAndHits(networkRequest('GET', 'orange.test'));
        [$blueToken, $blueHits] = tokenAndHits(networkRequest('GET', 'blue.network.test'));

        expect($mainHits)->toBe(1)
            ->and($mappedHits)->toBe(1)
            ->and($blueHits)->toBe(3)
            ->and(array_unique([$mainToken, $mappedToken, $blueToken]))->toHaveCount(3);
    });

    it('accepts a form post with the token of its own host', function (string $host): void {
        [$token] = tokenAndHits(networkRequest('GET', $host));

        networkRequest('POST', $host, ['_token' => $token])->assertOk();
    })->with('network hosts');

    it('rejects a form post with the token of another host', function (): void {
        [$blueToken] = tokenAndHits(networkRequest('GET', 'blue.network.test'));
        networkRequest('GET', 'orange.test');

        networkRequest('POST', 'orange.test', ['_token' => $blueToken])->assertStatus(419);
    });
});

describe('Laravel session with SESSION_DOMAIN set to the network domain', function (): void {
    beforeEach(function (): void {
        config(['session.domain' => '.network.test']);
    });

    it('shares the session between the main host and its subdomains', function (): void {
        [$blueToken, $blueHits] = tokenAndHits(networkRequest('GET', 'blue.network.test'));
        [$mainToken, $mainHits] = tokenAndHits(networkRequest('GET', 'network.test'));

        expect($blueHits)->toBe(1)
            ->and($mainHits)->toBe(2)
            ->and($mainToken)->toBe($blueToken);
    });

    it('sends a Domain attribute that the browser rejects on a mapped domain', function (): void {
        $cookie = sessionCookie(networkRequest('GET', 'orange.test'));

        expect($cookie->getDomain())->toBe('.network.test')
            ->and(jarAccepts($cookie, 'orange.test'))->toBeFalse()
            ->and(jarAccepts($cookie, 'network.test'))->toBeTrue()
            ->and(jarAccepts($cookie, 'blue.network.test'))->toBeTrue();
    });

    it('starts a new session on every request of a mapped domain', function (): void {
        [$firstToken, $first] = tokenAndHits(networkRequest('GET', 'orange.test'));
        [$secondToken, $second] = tokenAndHits(networkRequest('GET', 'orange.test'));

        expect($first)->toBe(1)->and($second)->toBe(1)->and($secondToken)->not->toBe($firstToken);
    });

    it('answers a form post on a mapped domain with 419', function (): void {
        [$token] = tokenAndHits(networkRequest('GET', 'orange.test'));

        networkRequest('POST', 'orange.test', ['_token' => $token])->assertStatus(419);
    });
});

describe('Laravel session on routes that skip the session stack', function (): void {
    it('sends no cookie on any host when wordpress.sessions is false', function (string $host): void {
        config(['wordpress.sessions' => false]);
        $this->app['router']->setRoutes(new RouteCollection);
        Route::middleware('web')->group(fn () => Route::wp('is_front_page', fn (): string => 'ok')
            ->withoutMiddleware(RouteServiceProvider::WORDPRESS_MIDDLEWARE));

        $response = networkRequest('GET', $host);

        $response->assertOk();

        expect($response->baseResponse->headers->getCookies())->toBe([]);
    })->with('network hosts');
});
