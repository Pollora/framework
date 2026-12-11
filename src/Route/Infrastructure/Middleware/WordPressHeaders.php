<?php

declare(strict_types=1);

namespace Pollora\Route\Infrastructure\Middleware;

use Closure;
use Illuminate\Http\Request;
use Pollora\Route\Domain\Contracts\WordPressRouteInterface;
use Pollora\Route\Infrastructure\Providers\RouteServiceProvider;
use Pollora\Support\Domain\Value;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Middleware to manage HTTP headers for WordPress responses.
 *
 * Applies header transformations in sequence:
 * 1. Adds the `X-Powered-By: Pollora` framework identification header
 * 2. Strips WordPress-generated cache headers (Cache-Control, Expires)
 *    for non-WordPress routes served to anonymous visitors
 * 3. Sets public cache directives for cacheable HTML responses served
 *    to non-authenticated visitors, unless the response is marked private
 *    through the `pollora/route/private_response` filter
 * 4. Marks private instead a response it would have made public that is bound
 *    to its visitor: it sets a cookie, its request has a session, or a
 *    `Cache-Control` already sent forbids shared storage
 *
 * Cache TTL is resolved from configuration in this order:
 * - `wordpress.cache.ttl.<condition>` — per WordPress condition (e.g. `is_front_page`, `is_single`)
 * - `wordpress.cache.max_age` — global default (default: 3600 seconds)
 * - `wordpress.cache.shared_max_age` — optional CDN/reverse proxy TTL (adds `s-maxage`)
 *
 * Header cleanup targets routes without a WordPress condition (i.e. pure Laravel
 * routes that pass through the WordPress middleware stack), preventing WordPress
 * from imposing `no-cache` defaults on content it doesn't own.
 *
 * The middleware respects application-level headers: Content-Type is never modified,
 * and explicit cache directives (`no-store`, `max-age`, `s-maxage`) set by controllers
 * or plugins are preserved. Non-HTML responses (JSON, PDF, binary downloads) are
 * left untouched by the cache logic.
 *
 * @see RouteServiceProvider::WORDPRESS_MIDDLEWARE
 */
class WordPressHeaders
{
    /**
     * The framework name used in the X-Powered-By header.
     */
    private const string FRAMEWORK_NAME = 'Pollora';

    /**
     * The HTTP header name for framework identification.
     */
    private const string FRAMEWORK_HEADER = 'X-Powered-By';

    /**
     * Handle the incoming request.
     *
     * Ensures the response is a Symfony Response instance, then applies
     * framework headers, WordPress header cleanup, and public cache directives.
     * Non-Symfony responses are wrapped in a new SymfonyResponse.
     *
     * @param  Request  $request  The incoming HTTP request
     * @param  Closure  $next  The next middleware handler in the pipeline
     * @return SymfonyResponse The response with adjusted headers
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        /** @var SymfonyResponse $response */
        $response = $next($request);

        if (! $response instanceof SymfonyResponse) {
            return new SymfonyResponse((string) $response);
        }

        $this->addFrameworkHeader($response);

        // Capture application-level cache restriction BEFORE cleanup,
        // since removeWordPressHeaders resets Cache-Control and Symfony
        // regenerates a default `no-cache, private` that is not intentional.
        $hasExplicitCacheConfig = $this->hasExplicitCacheDirectives($response);

        if ($this->shouldCleanupHeaders($request)) {
            $this->removeWordPressHeaders($response);
            // WordPress nocache headers were the source — not application intent
            $hasExplicitCacheConfig = false;
        }

        if ($this->isMarkedPrivate($request, $response)) {
            $this->applyPrivateCacheHeaders($response);
        } elseif (! $hasExplicitCacheConfig && $this->shouldApplyPublicCache($response)) {
            if ($this->isBoundToVisitor($request, $response)) {
                $this->applyPrivateCacheHeaders($response);
            } else {
                $this->applyPublicCacheHeaders($response);
            }
        }

        return $response;
    }

    /**
     * Ask the application and its packages whether this response is personal.
     *
     * An anonymous visitor can still receive content of their own (a cart, a
     * chosen currency): such a response must not be stored by a shared cache.
     * Any package may mark it with the `pollora/route/private_response` filter.
     * A callback returns `true` to mark the response, and otherwise passes the
     * value it received on, so it never undoes the mark of another one.
     */
    private function isMarkedPrivate(Request $request, SymfonyResponse $response): bool
    {
        return function_exists('apply_filters')
            && (bool) apply_filters('pollora/route/private_response', false, $request, $response);
    }

    /**
     * Whether the response belongs to this visitor, whoever is logged in.
     *
     * A cookie may be set by `setcookie()` or `session_start()`, which only PHP
     * knows of, or sit on the response. A session of the request, and a cookie
     * queued with Laravel, get theirs from middleware that runs after this one
     * (the `web` group around a route of routes/web.php): the response has no
     * cookie yet. A `Cache-Control` sent with `header()` that forbids shared
     * storage, as WordPress sends for a password protected post, stays in the
     * answer beside the one of the response, and so has the last word.
     */
    private function isBoundToVisitor(Request $request, SymfonyResponse $response): bool
    {
        return $request->hasSession()
            || $response->headers->getCookies() !== []
            || (app()->bound('cookie') && resolve('cookie')->getQueuedCookies() !== [])
            || preg_grep('/^(?:Set-Cookie:|Cache-Control:.*\b(?:private|no-store|no-cache)\b)/i', $this->sentHeaders()) !== [];
    }

    /**
     * Forbid shared caches to store the response.
     *
     * Wins over the directives already set, including explicit ones. The headers
     * a CDN reads in preference to `Cache-Control` are removed, and so is a
     * `Cache-Control` sent with `header()`: Symfony appends to it instead of
     * replacing it. A `no-store` response stays `no-store`, wherever the directive
     * came from.
     */
    private function applyPrivateCacheHeaders(SymfonyResponse $response): void
    {
        $noStore = $response->headers->hasCacheControlDirective('no-store')
            || preg_grep('/^Cache-Control:.*\bno-store\b/i', $this->sentHeaders()) !== [];

        foreach (['Cache-Control', 'Expires', 'CDN-Cache-Control', 'Surrogate-Control'] as $header) {
            $response->headers->remove($header);

            if (! headers_sent()) {
                header_remove($header);
            }
        }

        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache', true);
        $response->headers->addCacheControlDirective('must-revalidate', true);

        if ($noStore) {
            $response->headers->addCacheControlDirective('no-store', true);
        }
    }

    /**
     * Add the framework identification header to the response.
     *
     * Sets `X-Powered-By: Pollora` to identify responses served through
     * the Pollora framework. Can be disabled via wordpress.headers.x_powered_by config.
     *
     * @param  SymfonyResponse  $response  The response to modify
     */
    private function addFrameworkHeader(SymfonyResponse $response): void
    {
        if (config('wordpress.headers.x_powered_by', true) === false) {
            $response->headers->remove(self::FRAMEWORK_HEADER);

            return;
        }

        $response->headers->set(self::FRAMEWORK_HEADER, self::FRAMEWORK_NAME);
    }

    /**
     * Determine if WordPress-generated headers should be removed.
     *
     * Returns true when all of the following conditions are met:
     * - The route implements `WordPressRouteInterface`
     * - The route has no WordPress condition (pure Laravel route)
     * - The visitor is not authenticated (WordPress `is_user_logged_in()` returns false)
     *
     * Authenticated users keep WordPress headers to preserve admin bar behavior
     * and prevent caching of personalized content.
     *
     * @param  Request  $request  The current HTTP request
     * @return bool True if WordPress headers should be stripped
     */
    private function shouldCleanupHeaders(Request $request): bool
    {
        $route = $request->route();

        return $route instanceof WordPressRouteInterface &&
               ! $route->hasCondition() &&
               function_exists('is_user_logged_in') &&
               ! is_user_logged_in();
    }

    /**
     * Remove WordPress-generated cache headers from the response.
     *
     * Strips only Cache-Control and Expires headers that WordPress sets via
     * `nocache_headers()` and `WP::send_headers()`. Content-Type is intentionally
     * preserved as it belongs to the Symfony Response (set by Laravel or the
     * response type), not to WordPress's header pollution.
     *
     * @param  SymfonyResponse  $response  The response to clean up
     */
    private function removeWordPressHeaders(SymfonyResponse $response): void
    {
        $response->headers->remove('Cache-Control');
        $response->headers->remove('Expires');
    }

    /**
     * Determine if public cache headers should be applied to this response.
     *
     * Returns true only when all of the following conditions are met:
     * - WordPress functions are available
     * - The visitor is not authenticated (anonymous)
     * - No plugin has requested no-cache via `DONOTCACHEPAGE` (e.g. WooCommerce cart, checkout, account)
     * - The response is a standard content response (not streamed, binary, redirect, or empty)
     * - The response has an HTML content type (non-HTML responses like JSON, PDF, XML are skipped)
     *
     * @param  SymfonyResponse  $response  The response to evaluate
     * @return bool True if public cache directives should be applied
     */
    private function shouldApplyPublicCache(SymfonyResponse $response): bool
    {
        if (! function_exists('is_user_logged_in') || is_user_logged_in()) {
            return false;
        }

        if ($this->isNocacheRequested()) {
            return false;
        }

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        if ($response->isRedirection() || $response->isInformational() || $response->isEmpty()) {
            return false;
        }

        return $this->isHtmlResponse($response);
    }

    /**
     * Check if a cache plugin (e.g. WooCommerce) has requested no-cache via DONOTCACHEPAGE.
     *
     * @return bool True when caching must be suppressed
     */
    protected function isNocacheRequested(): bool
    {
        return defined('DONOTCACHEPAGE') && (bool) constant('DONOTCACHEPAGE');
    }

    /**
     * The headers PHP holds outside the response, such as those WordPress sends with `header()`.
     *
     * @return array<int, string>
     */
    protected function sentHeaders(): array
    {
        return headers_list();
    }

    /**
     * Determine if the response has an HTML content type.
     *
     * A response is considered HTML if its Content-Type header contains "text/html"
     * or if no Content-Type has been set (default assumption for web responses).
     *
     * @param  SymfonyResponse  $response  The response to check
     * @return bool True if the response is HTML
     */
    private function isHtmlResponse(SymfonyResponse $response): bool
    {
        $contentType = $response->headers->get('Content-Type', '');

        return $contentType === '' || str_contains((string) $contentType, 'text/html');
    }

    /**
     * Check if the response has explicit cache directives set by application code.
     *
     * Detects cache directives that go beyond Symfony's default (`no-cache, private`)
     * to determine if a controller, plugin, or middleware has intentionally configured
     * caching behavior. The following directives indicate explicit configuration:
     *
     * - `no-store` — response must not be cached at all
     * - `max-age` — specific browser cache TTL was set (e.g. `$response->setMaxAge(300)`)
     * - `s-maxage` — specific shared/CDN cache TTL was set (e.g. `$response->setSharedMaxAge(600)`)
     *
     * Symfony's `private` directive alone is NOT considered explicit because
     * ResponseHeaderBag always includes it as a default on responses without
     * explicit Cache-Control. However, `private` combined with `max-age` IS
     * detected (via the `max-age` check), covering the use case of
     * `$response->setPrivate()->setMaxAge(300)`.
     *
     * @param  SymfonyResponse  $response  The response to inspect
     * @return bool True if explicit cache directives are present
     */
    private function hasExplicitCacheDirectives(SymfonyResponse $response): bool
    {
        if ($response->headers->hasCacheControlDirective('no-store')) {
            return true;
        }

        if ($response->headers->hasCacheControlDirective('max-age')) {
            return true;
        }

        return $response->headers->hasCacheControlDirective('s-maxage');
    }

    /**
     * Apply public cache control headers for anonymous visitors.
     *
     * Replaces any existing Cache-Control and Expires headers with public caching directives:
     * - `public` — allows shared caches (CDN, reverse proxy) to store the response
     * - `must-revalidate` — ensures caches check freshness before serving stale content
     * - `max-age` — browser cache TTL resolved from per-condition or global config
     * - `s-maxage` — optional shared cache TTL from `wordpress.cache.shared_max_age`
     *
     * The `Expires` header is always removed when applying public cache to prevent
     * conflict with `Cache-Control` (WordPress sets `Expires` to a past date via
     * `WP::send_headers()`, which contradicts the `max-age` directive).
     *
     * @param  SymfonyResponse  $response  The response to configure for caching
     */
    private function applyPublicCacheHeaders(SymfonyResponse $response): void
    {
        $response->headers->remove('Cache-Control');
        $response->headers->remove('Expires');
        $response->setPublic();
        $response->headers->addCacheControlDirective('must-revalidate', true);
        $response->headers->addCacheControlDirective(
            'max-age',
            (string) $this->resolveMaxAge()
        );

        $sharedMaxAge = config('wordpress.cache.shared_max_age');
        if ($sharedMaxAge !== null) {
            $response->headers->addCacheControlDirective('s-maxage', Value::string($sharedMaxAge));
        }
    }

    /**
     * Resolve the max-age value from configuration.
     *
     * Checks per-condition TTL overrides first (`wordpress.cache.ttl.<condition>`),
     * then falls back to the global default (`wordpress.cache.max_age`, default: 3600).
     *
     * Per-condition TTL allows different cache durations for different WordPress
     * content types. For example:
     *
     * ```php
     * // config/wordpress.php
     * 'cache' => [
     *     'max_age' => 3600,
     *     'shared_max_age' => null,
     *     'ttl' => [
     *         'is_front_page' => 600,
     *         'is_single'     => 7200,
     *         'is_archive'    => 1800,
     *     ],
     * ]
     * ```
     *
     * @return int Cache TTL in seconds
     */
    private function resolveMaxAge(): int
    {
        $ttlMap = config('wordpress.cache.ttl', []);

        if (is_array($ttlMap)) {
            foreach ($ttlMap as $condition => $ttl) {
                if (function_exists($condition) && $condition()) {
                    return Value::int($ttl);
                }
            }
        }

        return Value::int(config('wordpress.cache.max_age', 3600), 3600);
    }
}
