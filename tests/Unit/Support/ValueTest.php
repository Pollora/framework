<?php

declare(strict_types=1);

use Pollora\Support\Domain\Value;

describe('Value', function (): void {
    it('casts a scalar to a string and gives the default for the rest', function (mixed $value, string $expected): void {
        expect(Value::string($value, 'none'))->toBe($expected);
    })->with([
        'string' => ['a', 'a'],
        'int' => [3, '3'],
        'float' => [1.5, '1.5'],
        'true' => [true, '1'],
        'false' => [false, ''],
        'null' => [null, 'none'],
        'array' => [['a'], 'none'],
    ]);

    it('has an empty string as its default string', function (): void {
        expect(Value::string(null))->toBe('');
    });

    it('keeps only a string as a nullable string', function (): void {
        expect(Value::nullableString('a'))->toBe('a')
            ->and(Value::nullableString(''))->toBe('')
            ->and(Value::nullableString(3))->toBeNull()
            ->and(Value::nullableString(null))->toBeNull();
    });

    it('casts a numeric value to an integer and gives the default for the rest', function (mixed $value, int $expected): void {
        expect(Value::int($value, 9))->toBe($expected);
    })->with([
        'int' => [4, 4],
        'numeric string' => ['12', 12],
        'float' => [2.9, 2],
        'text' => ['abc', 9],
        'null' => [null, 9],
        'array' => [[1], 9],
    ]);

    it('has zero as its default integer', function (): void {
        expect(Value::int('x'))->toBe(0);
    });

    it('gives an array as it is and an empty array otherwise', function (): void {
        expect(Value::array(['a' => 1]))->toBe(['a' => 1])
            ->and(Value::array('a'))->toBe([])
            ->and(Value::array(null))->toBe([]);
    });

    it('reads the array under a key', function (): void {
        expect(Value::arrayAt(['k' => [1, 2]], 'k'))->toBe([1, 2])
            ->and(Value::arrayAt(['k' => 'x'], 'k'))->toBe([])
            ->and(Value::arrayAt(['other' => [1]], 'k'))->toBe([])
            ->and(Value::arrayAt('k', 'k'))->toBe([]);
    });

    it('keeps the strings of a list and renumbers them', function (): void {
        expect(Value::stringList(['a', 1, 'b', null, ['c']]))->toBe(['a', 'b'])
            ->and(Value::stringList(['x' => 'a']))->toBe(['a'])
            ->and(Value::stringList('a'))->toBe([]);
    });

    it('keeps the string values of a map under their key', function (): void {
        expect(Value::stringMap(['alias' => 'Class', 'n' => 1, 5 => 'five']))->toBe(['alias' => 'Class', '5' => 'five'])
            ->and(Value::stringMap(null))->toBe([]);
    });

    it('keys the entries of a map by string', function (): void {
        expect(Value::map(['a' => 1, 2 => [3]]))->toBe(['a' => 1, '2' => [3]])
            ->and(Value::map('x'))->toBe([]);
    });
});
