<?php

declare(strict_types=1);

namespace Pollora\VersionCheck\Infrastructure\Sources;

/**
 * A JSON GET through WordPress's HTTP API, which honours the site's proxy settings.
 *
 * WordPress sends the headers of a request again when it follows a redirect,
 * whatever host it leads to. A request with headers of its own beyond `Accept`
 * therefore has its redirects followed here, within the origin it was sent to.
 */
class HttpGet
{
    /**
     * Redirects followed for a request with such headers: a renamed GitHub repository answers one.
     */
    private const int MAX_REDIRECTS = 5;

    /**
     * @param  array<string, string>  $headers  Any header but `Accept` is treated as a credential
     * @return mixed The decoded body of a 200 answer, null otherwise: a redirect that is not followed included
     */
    public function json(string $url, #[\SensitiveParameter] array $headers = []): mixed
    {
        if (! function_exists('wp_remote_get')) {
            return null;
        }

        $arguments = [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/json', ...$headers],
        ];

        $response = $this->carriesCredentials($headers)
            ? $this->getWithinOrigin($url, $arguments)
            : wp_remote_get($url, $arguments);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        return json_decode((string) wp_remote_retrieve_body($response), true);
    }

    /**
     * Whether a header may identify the caller. Only `Accept` is known not to, so
     * that a token sent under a name of its own is covered too.
     *
     * @param  array<string, string>  $headers
     */
    private function carriesCredentials(#[\SensitiveParameter] array $headers): bool
    {
        return array_filter(array_keys($headers), static fn (string $name): bool => strtolower($name) !== 'accept') !== [];
    }

    /**
     * A GET whose redirects are followed only to URLs written under the same
     * `scheme://host[:port]/` as the first one. Any other redirect, a relative one
     * included, is returned as the answer.
     *
     * The comparison is textual: nothing depends on how the transport would read
     * a URL written another way.
     *
     * @param  array{timeout: int, headers: array<string, string>}  $arguments
     * @return array<mixed>|\WP_Error What wp_remote_get() answered last
     */
    private function getWithinOrigin(string $url, #[\SensitiveParameter] array $arguments): mixed
    {
        $origin = preg_match('#^https?://[^/?\#\\\\]+#i', $url, $matches) === 1 ? $matches[0].'/' : null;
        $arguments['redirection'] = 0;
        $redirects = 0;

        do {
            $response = wp_remote_get($url, $arguments);

            if ($origin === null || is_wp_error($response)
                || ! in_array((int) wp_remote_retrieve_response_code($response), [301, 302, 303, 307, 308], true)) {
                break;
            }

            $url = wp_remote_retrieve_header($response, 'location');
        } while (is_string($url) && str_starts_with($url, $origin) && $redirects++ < self::MAX_REDIRECTS);

        return $response;
    }
}
