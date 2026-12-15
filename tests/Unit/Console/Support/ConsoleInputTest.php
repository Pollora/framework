<?php

declare(strict_types=1);

use Pollora\Console\Support\ConsoleInput;

describe('ConsoleInput::string', function (): void {
    it('converts the value as a string cast does', function (mixed $value, string $expected): void {
        expect(ConsoleInput::string($value))->toBe($expected);
    })->with([
        'a string' => ['hero', 'hero'],
        'an empty string' => ['', ''],
        'null' => [null, ''],
        'true' => [true, '1'],
        'false' => [false, ''],
        'an int' => [3, '3'],
        'a float' => [1.5, '1.5'],
        'an array' => [['a', 'b'], ''],
    ]);
});

describe('ConsoleInput::nullableString', function (): void {
    it('keeps null for a value that was not given', function (mixed $value, ?string $expected): void {
        expect(ConsoleInput::nullableString($value))->toBe($expected);
    })->with([
        'a string' => ['hero', 'hero'],
        'an empty string' => ['', ''],
        'null' => [null, null],
        'true' => [true, null],
        'false' => [false, null],
        'an int' => [3, '3'],
        'a float' => [1.5, '1.5'],
        'an array' => [['a'], null],
    ]);
});
