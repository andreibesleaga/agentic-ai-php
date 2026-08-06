<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/**
 * The two output streams, and the rule about which is which.
 *
 * Results go to stdout so a caller can pipe them; every warning, progress line
 * and offline notice goes to stderr so it survives that pipe. The offline
 * notice in particular has to be *seen*: it is the line that tells a reader the
 * report they are about to open contains no analysis at all.
 */
final readonly class Console
{
    public function __construct(
        private Output $stdout,
        private Output $stderr,
    ) {
    }

    public static function standard(): self
    {
        return new self(new StreamOutput(STDOUT), new StreamOutput(STDERR));
    }

    public function out(string $text): void
    {
        $this->stdout->write($text);
    }

    public function err(string $text): void
    {
        $this->stderr->write($text);
    }
}
