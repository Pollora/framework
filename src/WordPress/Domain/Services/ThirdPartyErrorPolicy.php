<?php

declare(strict_types=1);

namespace Pollora\WordPress\Domain\Services;

/**
 * Says which PHP errors a page survives: the warnings and notices of code the project did not write.
 *
 * Laravel turns a warning into an exception; WordPress core and its plugins are written to carry
 * on after one.
 */
final class ThirdPartyErrorPolicy
{
    private const int TOLERATED_LEVELS = E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE;

    /**
     * @param  list<string>  $directories  Where third-party code lives: WordPress core, plugins and must-use plugins
     */
    public function tolerates(int $level, string $file, array $directories): bool
    {
        if (($level & self::TOLERATED_LEVELS) === 0) {
            return false;
        }

        $file = $this->normalize($file);

        foreach ($directories as $directory) {
            $directory = rtrim($this->normalize($directory), '/');

            if ($directory !== '' && str_starts_with($file, $directory.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The real path, as PHP reports the file of an error, with forward slashes.
     */
    private function normalize(string $path): string
    {
        if ($path === '') {
            return '';
        }

        // Code run by eval() has no real path: it keeps the one PHP gives it
        $real = realpath($path);

        return str_replace('\\', '/', $real === false ? $path : $real);
    }
}
