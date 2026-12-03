<?php

declare(strict_types=1);

namespace Pollora\Modules\Infrastructure\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Pollora\Modules\Domain\Exceptions\ModuleException;
use Throwable;

/**
 * Reads the SHA-256 a module author publishes next to a GitHub release.
 *
 * The author attaches an asset named {@see self::ASSET} to the release of a tag.
 * It holds the SHA-256 of the archive `archive/refs/tags/<tag>.zip`, as one line
 * of `sha256sum` output (`<digest>  <file name>`, the name being ignored) or as
 * the digest alone.
 *
 * Only a definite absence, a 404 answered by github.com itself, means that nothing
 * is published. Everything else (network error, other status, a 404 from the host
 * the asset redirects to, content that is not a digest) throws: a checksum that
 * may exist and cannot be read must not pass for a checksum that does not exist.
 *
 * No credential is sent, to github.com or to the host it redirects to.
 *
 * @internal
 */
final class ReleaseChecksum
{
    /**
     * Name of the release asset.
     */
    public const string ASSET = 'module.sha256';

    /**
     * Largest checksum file accepted, in bytes: one line needs far less.
     */
    private const int MAX_BYTES = 4096;

    /**
     * Bytes after which a transfer is cut, whatever the answer is.
     *
     * Well above {@see self::MAX_BYTES} on purpose: the body of a 404 is not the
     * checksum file, and cutting it short would turn an absence into a failure.
     */
    private const int MAX_TRANSFER_BYTES = 1024 * 1024;

    private const int MAX_REDIRECTS = 5;

    /**
     * The digest published with the release of a tag.
     *
     * @param  string  $repository  Repository in `owner/repo` format, already validated
     * @param  string  $tag  Plain tag name, already validated
     * @return string|null The digest in lowercase, or null when no checksum is published
     *
     * @throws ModuleException When it cannot be told whether a checksum is published, or it cannot be read
     */
    public function publishedFor(string $repository, string $tag): ?string
    {
        $source = sprintf('https://github.com/%s/releases/download/%s/%s', $repository, $tag, self::ASSET);
        $url = $source;
        $onGitHub = true;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = $this->request($url, $source);
            $status = $response->status();

            if ($status === 200) {
                return $this->parse($response->body(), $source);
            }

            if ($status === 404 && $onGitHub) {
                return null;
            }

            if (! in_array($status, [301, 302, 303, 307, 308], true)) {
                throw ModuleException::checksumUnavailable($source, 'HTTP '.$status);
            }

            $url = $this->redirectTarget($url, $response->header('Location'), $source);
            $onGitHub = $onGitHub && strtolower((string) parse_url($url, PHP_URL_HOST)) === 'github.com';
        }

        throw ModuleException::checksumUnavailable($source, 'too many redirects');
    }

    /**
     * One request, redirects left to the caller so that it knows which host answered.
     *
     * The failure of the client is not chained: its message can hold the signed
     * URL of the asset storage.
     */
    private function request(string $url, string $source): Response
    {
        $tooLarge = false;

        try {
            return Http::withoutRedirecting()->withOptions([
                'progress' => function (int $downloadTotal, int $downloaded) use (&$tooLarge, $source): void {
                    if (max($downloadTotal, $downloaded) > self::MAX_TRANSFER_BYTES) {
                        $tooLarge = true;

                        throw ModuleException::checksumMalformed($source);
                    }
                },
            ])->get($url);
        } catch (Throwable) {
            throw $tooLarge
                ? ModuleException::checksumMalformed($source)
                : ModuleException::checksumUnavailable($source, 'the request failed');
        }
    }

    /**
     * Where a redirect leads: HTTPS only.
     */
    private function redirectTarget(string $from, string $location, string $source): string
    {
        // A path alone stays on the host that answered
        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            $location = 'https://'.parse_url($from, PHP_URL_HOST).$location;
        }

        if (! str_starts_with($location, 'https://')) {
            throw ModuleException::checksumUnavailable($source, 'redirect to something other than an HTTPS URL');
        }

        return $location;
    }

    /**
     * The digest held by the checksum file: exactly one non-empty line.
     */
    private function parse(string $content, string $source): string
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw ModuleException::checksumMalformed($source);
        }

        $lines = array_values(array_filter(
            array_map(trim(...), (array) preg_split('/\r\n|\r|\n/', $content)),
            fn (string $line): bool => $line !== ''
        ));

        if (count($lines) !== 1 || preg_match('/^([0-9a-f]{64})(?:[ \t]+\S.*)?$/iD', $lines[0], $matches) !== 1) {
            throw ModuleException::checksumMalformed($source);
        }

        return strtolower($matches[1]);
    }
}
