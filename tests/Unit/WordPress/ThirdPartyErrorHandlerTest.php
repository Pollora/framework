<?php

declare(strict_types=1);

use Pollora\WordPress\Infrastructure\Services\ThirdPartyErrorHandler;

/**
 * Runs a callback with the handler registered over one that records what reaches it.
 *
 * @return array{logged: list<string>, forwarded: list<string>}
 */
function underThirdPartyHandler(Closure $callback, ?Closure $log = null): array
{
    $logged = [];
    $forwarded = [];

    set_error_handler(function (int $level, string $message) use (&$forwarded): bool {
        $forwarded[] = $message;

        return true;
    });

    ThirdPartyErrorHandler::register(thirdParty(...), $log ?? function (string $message) use (&$logged): void {
        $logged[] = $message;
    });

    $handler = set_error_handler(static fn (): bool => true);
    restore_error_handler();

    try {
        $callback($handler);
    } finally {
        restore_error_handler();
        restore_error_handler();
    }

    return ['logged' => $logged, 'forwarded' => $forwarded];
}

/**
 * @return list<string>
 */
function thirdParty(): array
{
    return ['/site/cms/'];
}

function coreFile(): string
{
    return '/site/cms/wp-includes/functions.php';
}

beforeEach(function (): void {
    $this->errorReporting = error_reporting(E_ALL);
});

afterEach(function (): void {
    error_reporting($this->errorReporting);
});

describe('ThirdPartyErrorHandler', function (): void {
    it('logs different messages raised from the same line', function (): void {
        $result = underThirdPartyHandler(function (callable $handler): void {
            $handler(E_USER_WARNING, 'themes', coreFile(), 10);
            $handler(E_USER_WARNING, 'plugins', coreFile(), 10);
            $handler(E_USER_WARNING, 'themes', coreFile(), 10);
        });

        expect($result['logged'])->toBe(['themes', 'plugins']);
    });

    it('logs the same message again from another file, line or level', function (): void {
        $result = underThirdPartyHandler(function (callable $handler): void {
            $handler(E_USER_WARNING, 'same', coreFile(), 10);
            $handler(E_USER_WARNING, 'same', '/site/cms/other.php', 10);
            $handler(E_USER_WARNING, 'same', coreFile(), 11);
            $handler(E_USER_NOTICE, 'same', coreFile(), 10);
        });

        expect($result['logged'])->toHaveCount(4);
    });

    it('tells the logger where the warning was raised and its level', function (): void {
        $contexts = [];

        underThirdPartyHandler(
            function (callable $handler): void {
                $handler(E_WARNING, 'undefined key', coreFile(), 10);
            },
            function (string $message, array $context) use (&$contexts): void {
                $contexts[] = $context;
            },
        );

        expect($contexts)->toBe([['file' => coreFile(), 'line' => 10, 'level' => E_WARNING]]);
    });

    it('answers what the previous handler answers: only false leaves the error to PHP', function (mixed $answer, bool $expected): void {
        set_error_handler(static fn (): mixed => $answer);
        ThirdPartyErrorHandler::register(thirdParty(...), static function (): void {});
        $handler = set_error_handler(static fn (): bool => true);
        restore_error_handler();

        try {
            expect($handler(E_USER_WARNING, 'mine', '/site/app/a.php', 1))->toBe($expected);
        } finally {
            restore_error_handler();
            restore_error_handler();
        }
    })->with([
        'false' => [false, false],
        'nothing' => [null, true],
        'true' => [true, true],
    ]);

    it('keeps and logs a warning of WordPress, once per place', function (): void {
        $result = underThirdPartyHandler(function (callable $handler): void {
            expect($handler(E_USER_WARNING, 'update check failed', coreFile(), 10))->toBeTrue()
                ->and($handler(E_USER_WARNING, 'update check failed', coreFile(), 10))->toBeTrue()
                ->and($handler(E_USER_WARNING, 'another line', coreFile(), 11))->toBeTrue();
        });

        expect($result)->toBe(['logged' => ['update check failed', 'another line'], 'forwarded' => []]);
    });

    it('hands an error of the project on to the previous handler', function (): void {
        $result = underThirdPartyHandler(function (): void {
            trigger_error('mine', E_USER_WARNING);
        });

        expect($result)->toBe(['logged' => [], 'forwarded' => ['mine']]);
    });

    it('leaves an error outside error_reporting() to the previous handler', function (): void {
        $result = underThirdPartyHandler(function (callable $handler): void {
            error_reporting(E_ERROR);
            $handler(E_USER_WARNING, 'silenced', coreFile(), 10);
        });

        expect($result)->toBe(['logged' => [], 'forwarded' => ['silenced']]);
    });

    it('registers once, whatever the number of boots', function (): void {
        underThirdPartyHandler(function (callable $handler): void {
            ThirdPartyErrorHandler::register(thirdParty(...), static function (): void {});

            $current = set_error_handler(static fn (): bool => true);
            restore_error_handler();

            expect($current)->toBe($handler);
        });
    });

    it('falls back to the PHP error log when the logger fails', function (): void {
        $file = tempnam(sys_get_temp_dir(), 'pollora-log');
        $previous = ini_set('error_log', $file);

        try {
            underThirdPartyHandler(
                function (callable $handler): void {
                    expect($handler(E_WARNING, 'undefined key', coreFile(), 10))->toBeTrue();
                },
                function (): void {
                    throw new RuntimeException('no log');
                },
            );

            expect(file_get_contents($file))->toContain('undefined key in '.coreFile().' on line 10');
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }
    });

    it('lets PHP handle the error when there was no previous handler', function (): void {
        set_error_handler(null);

        ThirdPartyErrorHandler::register(thirdParty(...), static function (): void {});

        $handler = set_error_handler(static fn (): bool => true);
        restore_error_handler();

        try {
            expect($handler(E_USER_WARNING, 'mine', __FILE__, 1))->toBeFalse();
        } finally {
            restore_error_handler();
            restore_error_handler();
        }
    });
});
