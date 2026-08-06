<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/**
 * The `analyze` command's flags.
 *
 * `concurrency` is accepted and reported, not obeyed: NeuronAI's default
 * executor runs the fan-out branches one after another, which is what this port
 * specifies. The flag stays because the TypeScript original and the Python port
 * both have it and a reader comparing the three should see where the difference
 * is, rather than find the option silently missing.
 */
final readonly class AnalyzeOptions
{
    public const int DEFAULT_CONCURRENCY = 5;

    /** @param list<string> $series when non-empty, only these series ids are processed */
    public function __construct(
        public int $concurrency = self::DEFAULT_CONCURRENCY,
        public bool $verbose = false,
        public array $series = [],
    ) {
    }
}
