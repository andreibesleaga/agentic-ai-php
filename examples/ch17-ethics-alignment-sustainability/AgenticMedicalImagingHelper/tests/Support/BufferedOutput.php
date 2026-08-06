<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Output;

/** An {@see Output} that remembers what was written to it. */
final class BufferedOutput implements Output
{
    private string $buffer = '';

    public function write(string $text): void
    {
        $this->buffer .= $text;
    }

    public function text(): string
    {
        return $this->buffer;
    }
}
