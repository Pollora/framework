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
