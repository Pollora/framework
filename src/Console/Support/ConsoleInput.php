<?php

declare(strict_types=1);

namespace Pollora\Console\Support;

/**
 * Narrows what Command::argument() and Command::option() return
 * (array|bool|float|int|string|null) to the string the commands work with.
 *
 * The two methods keep the conversions the commands already made: string()
 * stands for a `(string)` cast, nullableString() for passing the value on
 * where null means "not given". Neither turns an array into "Array".
 *
 * @internal
 */
final class ConsoleInput
{
    /**
     * The value as a string, as a `(string)` cast gives it: null and false
     * become '', true '1'. An array, which only a multiple-value argument or
     * option gives, becomes ''.
     */
    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The value as a string, or null when it was not given: null, a flag
     * (true or false) and an array have no single string value.
     */
    public static function nullableString(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) || is_float($value) ? (string) $value : null;
    }
}
