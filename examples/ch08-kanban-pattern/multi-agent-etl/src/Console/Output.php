<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Console;

/**
 * Where the pipeline's narration goes.
 *
 * The Human-in-the-Loop messages are printed *while* the board is blocked, not
 * collected and returned at the end, so the pipeline needs somewhere to write
 * mid-run. One interface with one production implementation is normally a smell;
 * here it is the test seam that keeps the assertions on what the operator sees
 * from depending on output buffering.
 */
interface Output
{
    public function line(string $text): void;
}
