<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Support;

use AgenticAi\Ch08\MultiAgentEtl\Console\Output;

use function implode;

/**
 * An {@see Output} that keeps what the pipeline said, so assertions can read the
 * operator's console without touching output buffering.
 */
final class RecordingOutput implements Output
{
    /** @var list<string> */
    public array $lines = [];

    public function line(string $text): void
    {
        $this->lines[] = $text;
    }

    public function text(): string
    {
        return implode("\n", $this->lines);
    }
}
