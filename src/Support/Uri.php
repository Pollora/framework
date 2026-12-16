<?php

declare(strict_types=1);

namespace Pollora\Support;

use Pollora\Support\Domain\Value;

/**
 * Utility class for URI manipulation.
 *
 * This class provides methods to manipulate and format URIs,
 * particularly for handling slashes and rebuilding URLs from
 * their components.
 */
class Uri
{
    /**
     * Removes the trailing slash from a URL if present.
     *
     * @param  string|null  $url  The URL to process
     * @return string|null The URL without trailing slash or null if input is null
     */
    public function removeTrailingSlash(?string $url): ?string
    {
        if (in_array($url, [null, '', '0'], true)) {
            return $url;
        }

        $urlParts = parse_url($url);

        // If the URL cannot be parsed, simply trim the trailing slash and
        // return the result. This avoids throwing errors when `parse_url`
        // returns false for malformed URLs.
        if ($urlParts === false) {
            return rtrim($url, '/');
        }

        $urlParts['path'] ??= '';
        $urlParts['path'] = rtrim($urlParts['path'], '/');

        return $this->buildUrl($urlParts);
    }

    /**
     * Rebuilds a URL from its components.
     *
     * @param  array<mixed>  $parts  The URL components (scheme, host, port, path, query, fragment)
     * @return string The rebuilt URL
     */
    protected function buildUrl(array $parts): string
    {
        $scheme = Value::string($parts['scheme'] ?? '');
        $host = Value::string($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.Value::string($parts['port']) : '';
        $path = Value::string($parts['path'] ?? '');
        $query = isset($parts['query']) ? '?'.Value::string($parts['query']) : '';
        $fragment = isset($parts['fragment']) ? '#'.Value::string($parts['fragment']) : '';

        return $scheme
            ? sprintf('%s://%s%s%s%s%s', $scheme, $host, $port, $path, $query, $fragment)
            : $host.$port.$path.$query.$fragment;
    }
}
