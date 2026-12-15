<?php

declare(strict_types=1);

use Pollora\Console\Exceptions\StubNotReadableException;

it('names the stub that could not be read and says how to fix it', function (): void {
    $exception = StubNotReadableException::for('/stubs/block.json.stub');

    expect($exception)->toBeInstanceOf(RuntimeException::class)
        ->and($exception->getMessage())->toBe('Unable to read the stub "/stubs/block.json.stub". Check that the file exists and is readable; a published stub can be removed to fall back to the one Pollora ships.');
});
