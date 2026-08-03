<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

/**
 * Where the loop's Thought / Act / Observe narration goes.
 *
 * An I/O seam, so the loop itself neither prints nor reads a clock:
 * {@see ConsoleTrace} writes the timestamped lines the TypeScript original
 * prints, {@see RecordedTrace} keeps them in memory for assertions.
 */
interface Trace
{
    public function log(string $tag, string $body): void;
}
