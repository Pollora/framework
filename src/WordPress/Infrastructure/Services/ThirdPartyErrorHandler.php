<?php

declare(strict_types=1);

namespace Pollora\WordPress\Infrastructure\Services;

use Closure;
use Pollora\WordPress\Domain\Services\ThirdPartyErrorPolicy;
use Throwable;

/**
 * Error handler standing in front of Laravel's: it logs the warnings and notices of WordPress and
 * its plugins, and hands every other error on to the handler it replaced.
 */
final class ThirdPartyErrorHandler
{
    /**
     * @var callable|null
     */
    private $previous;

    /**
     * Errors already logged, so a warning raised in a loop is written once. The message is part of
     * the key: everything wp_trigger_error() raises comes from the same line of WordPress.
     *
     * @var array<string, array<int, array<int, array<string, true>>>> By file, line, level and message
     */
    private array $logged = [];

    /**
     * @param  Closure(): list<string>  $directories
     * @param  Closure(string, array<string, mixed>): void  $log
     */
    private function __construct(
        private readonly ThirdPartyErrorPolicy $policy,
        private readonly Closure $directories,
        private readonly Closure $log,
    ) {}

    /**
     * Stand in front of the current error handler, unless one of these already does.
     *
     * @param  Closure(): list<string>  $directories  Where third-party code lives, read at each error
     * @param  Closure(string, array<string, mixed>): void  $log
     */
    public static function register(Closure $directories, Closure $log): void
    {
        $handler = new self(new ThirdPartyErrorPolicy, $directories, $log);
        $previous = set_error_handler($handler);

        if ($previous instanceof self) {
            restore_error_handler();

            return;
        }

        $handler->previous = $previous;
    }

    /**
     * Answers true for an error it keeps, so PHP neither throws nor prints it.
     */
    public function __invoke(int $level, string $message, string $file = '', int $line = 0): bool
    {
        // A level left out of error_reporting(), by `@` or by WordPress, is not ours to log
        if ((error_reporting() & $level) !== 0 && $this->policy->tolerates($level, $file, ($this->directories)())) {
            $this->logOnce($level, $message, $file, $line);

            return true;
        }

        // As PHP reads it: only false hands the error on to the internal handler
        return $this->previous !== null && ($this->previous)($level, $message, $file, $line) !== false;
    }

    private function logOnce(int $level, string $message, string $file, int $line): void
    {
        if (isset($this->logged[$file][$line][$level][$message])) {
            return;
        }

        // Marked before writing: a logger that raises the same warning does not come back here
        $this->logged[$file][$line][$level][$message] = true;

        try {
            ($this->log)($message, ['file' => $file, 'line' => $line, 'level' => $level]);
        } catch (Throwable) {
            // The logger is not usable yet, or is broken: the page still goes on
            error_log(sprintf('%s in %s on line %d', $message, $file, $line));
        }
    }
}
