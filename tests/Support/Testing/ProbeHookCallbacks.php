<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

/**
 * Callbacks of one code shared by several classes, to tell what makes two hooked callbacks "the same code".
 */
abstract class ProbeHookCallbacks
{
    public function closure(): \Closure
    {
        return fn (): null => null;
    }

    public function run(): void {}

    public function other(): void {}

    public static function staticRun(): void {}
}
