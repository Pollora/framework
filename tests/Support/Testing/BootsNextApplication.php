<?php

declare(strict_types=1);

namespace Tests\Support\Testing;

/**
 * Lets one test follow what several applications of the same process leave to each other.
 *
 * Spread over several tests, such a scenario holds only when all of them run, in order, and a run filtered by name or
 * by coverage (the mutation gate) selects some of them.
 */
trait BootsNextApplication
{
    public function bootNextApplication(): void
    {
        // What the framework does between two tests, trait set-up and tear-down included
        $this->tearDown();
        $this->setUp();
    }
}
