<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * A `which`-style lookup — one of this example's two I/O seams.
 *
 * It exists as an interface for exactly one reason: the test suite must be able
 * to describe a machine with (or without) Composer on `PATH` without depending
 * on the machine that happens to be running the tests.
 */
interface BinaryLocator
{
    /** Absolute path to the executable, or null when it is not on `PATH`. */
    public function locate(string $binary): ?string;
}
