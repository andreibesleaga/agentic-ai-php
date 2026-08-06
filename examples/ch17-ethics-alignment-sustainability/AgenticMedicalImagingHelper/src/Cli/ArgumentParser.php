<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/**
 * The `analyze` command line, parsed by hand.
 *
 * No CLI framework: the surface is one subcommand, two positionals and three
 * flags, and the TypeScript original's `commander` usage is the only thing a
 * library would be replicating. Written out, it stays readable next to the
 * Python port's `argparse` block.
 */
final readonly class ArgumentParser
{
    public const string USAGE = <<<'TEXT'
    Usage: main.php [analyze <inputDir> [outputDir] [options]]

    AI-powered medical image analysis with temporal evolution tracking.
    Educational use only — not a diagnostic device.

    With no arguments it runs an offline demo over synthetic images.

    Options:
      -s, --series <ID>...    Only process the named series IDs
      -c, --concurrency <n>   Max parallel model calls (default: 5; this port runs sequentially)
      -v, --verbose           Print progress information to stderr
      -h, --help              Show this message
    TEXT;

    /**
     * @param  list<string> $args everything after the `analyze` keyword
     * @throws UsageException when a required argument or flag value is missing
     */
    public function parse(array $args): AnalyzeCommand
    {
        $parsed = $this->collect($args);

        if ($parsed['positional'] === []) {
            throw new UsageException('analyze requires an input directory.');
        }

        return new AnalyzeCommand(
            $parsed['positional'][0],
            $parsed['positional'][1] ?? null,
            new AnalyzeOptions(max(1, $parsed['concurrency']), $parsed['verbose'], $parsed['series']),
        );
    }

    /**
     * One pass over the arguments. `-s` starts collecting series ids and any
     * following flag stops it, which is how `argparse`'s `nargs="+"` behaves in
     * the Python port.
     *
     * @param  list<string> $args
     * @return array{positional: list<string>, series: list<string>, concurrency: int, verbose: bool}
     */
    private function collect(array $args): array
    {
        $positional = [];
        $series = [];
        $concurrency = AnalyzeOptions::DEFAULT_CONCURRENCY;
        $verbose = false;
        $collectingSeries = false;

        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];
            $collectingSeries = $collectingSeries && !str_starts_with($arg, '-');

            match (true) {
                $arg === '-v' || $arg === '--verbose' => $verbose = true,
                $arg === '-s' || $arg === '--series' => $collectingSeries = true,
                $arg === '-c' || $arg === '--concurrency' => $concurrency = $this->intValue($args, ++$i, $arg),
                $collectingSeries => $series[] = $arg,
                str_starts_with($arg, '-') => throw new UsageException("Unknown option: {$arg}"),
                default => $positional[] = $arg,
            };
        }

        return [
            'positional' => $positional,
            'series' => $series,
            'concurrency' => $concurrency,
            'verbose' => $verbose,
        ];
    }

    /** @param list<string> $args */
    private function intValue(array $args, int $index, string $flag): int
    {
        if (!isset($args[$index])) {
            throw new UsageException("{$flag} needs a value.");
        }

        return (int) $args[$index];
    }
}
