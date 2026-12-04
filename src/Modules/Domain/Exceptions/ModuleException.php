<?php

declare(strict_types=1);

namespace Pollora\Modules\Domain\Exceptions;

use Exception;

final class ModuleException extends Exception
{
    public static function notFound(string $name): self
    {
        return new self(sprintf('Module [%s] not found.', $name));
    }

    public static function alreadyEnabled(string $name): self
    {
        return new self(sprintf('Module [%s] is already enabled.', $name));
    }

    public static function alreadyDisabled(string $name): self
    {
        return new self(sprintf('Module [%s] is already disabled.', $name));
    }

    public static function cannotEnable(string $name, string $reason = ''): static
    {
        $message = sprintf('Cannot enable module [%s]', $name);
        if ($reason !== '' && $reason !== '0') {
            $message .= ': '.$reason;
        }

        return new self($message);
    }

    public static function cannotDisable(string $name, string $reason = ''): static
    {
        $message = sprintf('Cannot disable module [%s]', $name);
        if ($reason !== '' && $reason !== '0') {
            $message .= ': '.$reason;
        }

        return new self($message);
    }

    /**
     * @param  string  $repository  The GitHub repository whose information could not be read
     */
    public static function repositoryUnreachable(string $repository): self
    {
        return new self('Unable to fetch repository information for '.$repository.'. Check the repository name and that GitHub is reachable.');
    }

    public static function archiveNotDownloaded(string $url): self
    {
        return new self('Unable to download archive from '.$url.'. Check the release exists and that GitHub is reachable.');
    }

    public static function archiveTooLarge(string $url, int $maxBytes): self
    {
        return new self(sprintf('The archive at %s is larger than the %d MiB ceiling: download refused.', $url, intdiv($maxBytes, 1024 * 1024)));
    }

    /**
     * @param  string  $repository  The GitHub repository whose tags could not be listed
     * @param  string  $reason  What kept the list from being read
     */
    public static function tagListUnavailable(string $repository, string $reason): self
    {
        return new self(sprintf('Unable to read the list of tags of %s (%s), so the version to install is unknown. Nothing was downloaded: the default branch has no checksum and is not installed instead. Retry later, or ask for an explicit version (--repo-version), whose checksum is checked as usual.', $repository, $reason));
    }

    /**
     * The list of tags was answered with another status than 200 and 404.
     *
     * @param  string  $repository  The GitHub repository whose tags could not be listed
     * @param  int  $status  HTTP status of the answer
     * @param  bool  $authenticated  Whether a token was sent
     */
    public static function tagListRefused(string $repository, int $status, bool $authenticated): self
    {
        $message = self::tagListUnavailable($repository, 'HTTP '.$status)->getMessage();

        if ($authenticated && in_array($status, [401, 403, 429], true)) {
            $message .= ' The request was sent with the token of MODULES_GITHUB_TOKEN (modules.versions.github_token): check that it is still valid, has not reached its rate limit and may read this repository.';
        } elseif (! $authenticated && in_array($status, [403, 429], true)) {
            $message .= ' GitHub allows 60 anonymous requests an hour for each IP address: to authenticate them, set MODULES_GITHUB_TOKEN in the environment (modules.versions.github_token) to a GitHub token, and run php artisan config:clear if the configuration is cached.';
        }

        return new self($message);
    }

    public static function gitHubTokenMalformed(): self
    {
        return new self('The GitHub token of MODULES_GITHUB_TOKEN (modules.versions.github_token) holds a space, a line break or a character outside ASCII, which no token has. Nothing was sent: fix or remove the value.');
    }

    public static function checksumMismatch(string $url, string $expected, string $actual): self
    {
        return new self(sprintf('Checksum mismatch for %s: the release publishes SHA-256 %s, the downloaded archive has %s. Nothing was extracted. Do not install it unless the module author explains the difference.', $url, $expected, $actual));
    }

    /**
     * @param  string  $url  Address of the checksum asset
     * @param  string  $reason  What kept it from being read
     */
    public static function checksumUnavailable(string $url, string $reason): self
    {
        return new self(sprintf('Unable to read the checksum at %s (%s), so it cannot be ruled out that one is published. Nothing was extracted: try again.', $url, $reason));
    }

    public static function checksumMalformed(string $url): self
    {
        return new self('The checksum at '.$url.' is not one line of sha256sum output. Nothing was extracted: the module author has to republish it.');
    }

    public static function archiveNotReadable(string $path): self
    {
        return new self('Unable to open ZIP archive: '.$path.'. The download may be incomplete: try again.');
    }

    public static function archiveEmpty(string $path): self
    {
        return new self('No extracted folder found in '.$path.'. The archive has no module folder: check the release asset.');
    }
}
