<?php

declare(strict_types=1);

namespace Pollora\Support\Domain;

/**
 * Narrows the `mixed` values the framework reads from outside its own types
 * (configuration, `json_decode()`, WordPress options, the discovery results)
 * to the types it works with.
 *
 * Each method keeps what is usable in the value and falls back to a default
 * for the rest, so a malformed file or option never reaches a typed signature.
 *
 * @internal
 */
final class Value
{
    /**
     * The value as a string: a scalar is cast as `(string)` does, anything
     * else gives the default.
     */
    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * The value when it is a string, otherwise null.
     */
    public static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * The value as an integer: an integer, or a numeric value cast as
     * `(int)` does; anything else gives the default.
     */
    public static function int(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * The value when it is an array, otherwise an empty array.
     *
     * @return array<array-key, mixed>
     */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The array under a string key of an array, otherwise an empty array.
     *
     * @return array<array-key, mixed>
     */
    public static function arrayAt(mixed $value, string $key): array
    {
        return is_array($value) && is_array($value[$key] ?? null) ? $value[$key] : [];
    }

    /**
     * The strings of an array, in order; what is not a string is left out.
     *
     * @return list<string>
     */
    public static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
    }

    /**
     * The string values of an array by their key as a string; what is not a
     * string is left out.
     *
     * @return array<string, string>
     */
    public static function stringMap(mixed $value): array
    {
        $map = [];

        foreach (self::array($value) as $key => $item) {
            if (is_string($item)) {
                $map[(string) $key] = $item;
            }
        }

        return $map;
    }

    /**
     * The entries of an array by their key as a string.
     *
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        $map = [];

        foreach (self::array($value) as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }
}
