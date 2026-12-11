<?php

declare(strict_types=1);

namespace Pollora\Console\Exceptions;

/**
 * A generator command could not read the stub it builds a file from.
 */
final class StubNotReadableException extends \RuntimeException
{
    /**
     * @param  string  $path  The stub file that could not be read
     */
    public static function for(string $path): self
    {
        return new self(sprintf(
            'Unable to read the stub "%s". Check that the file exists and is readable; a published stub can be removed to fall back to the one Pollora ships.',
            $path,
        ));
    }
}
