<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Console;

use function fwrite;

use const PHP_EOL;
use const STDOUT;

/**
 * The production {@see Output}: one line to STDOUT, unbuffered.
 *
 * Tests never use this one — they pass a recording implementation — so it stays
 * as thin as it looks.
 */
final readonly class StdoutOutput implements Output
{
    public function line(string $text): void
    {
        fwrite(STDOUT, $text . PHP_EOL);
    }
}
