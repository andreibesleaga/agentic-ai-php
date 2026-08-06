<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/** A parsed `analyze` invocation: where to read, where to write, and how. */
final readonly class AnalyzeCommand
{
    public function __construct(
        public string $inputDir,
        public ?string $outputDir,
        public AnalyzeOptions $options,
    ) {
    }
}
