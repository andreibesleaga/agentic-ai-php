<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/**
 * Somewhere to write text. The seam exists so tests can read what the CLI said
 * without redirecting the process's own streams.
 */
interface Output
{
    public function write(string $text): void;
}
