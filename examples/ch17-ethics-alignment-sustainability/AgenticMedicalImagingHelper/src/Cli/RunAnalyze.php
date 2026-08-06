<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;

/**
 * The `analyze` command — port of `main/run-analyze.ts`.
 *
 * Kept apart from `bin/main.php` so tests can drive it directly, with an
 * explicit {@see VisionModel} and an explicit clock, instead of parsing a
 * command line and reading the environment. It returns an {@see ExitCode}; it
 * never calls `exit`.
 *
 * Everything it does is decide *what to say and what to return*. The pipeline
 * itself lives in {@see AnalysisPipeline}.
 */
final readonly class RunAnalyze
{
    public const string OFFLINE_NOTICE =
        "No GOOGLE_API_KEY (or GEMINI_API_KEY) set — running OFFLINE.\n"
        . "Reports will contain a fixed placeholder, not an analysis of your images.\n";

    public const string LOG_PREFIX = '[medical-imaging] ';

    public function __construct(
        private Console $console,
        private AnalysisPipeline $pipeline,
    ) {
    }

    public function run(string $inputDir, ?string $outputDir, AnalyzeOptions $options, VisionModel $model): ExitCode
    {
        $resolvedInput = $this->absolutePath($inputDir);

        $this->announce($options, $model, $resolvedInput);

        try {
            $series = $this->pipeline->scan($resolvedInput, $options->series);
        } catch (FileScanException $error) {
            return $this->refuse("Error scanning input: {$error->getMessage()}\n", ExitCode::InputUnreadable);
        }

        if ($series === []) {
            return $this->refuse(
                "No image series found in: {$resolvedInput}\n"
                . "Ensure sub-directories exist with .png/.jpg/.jpeg images.\n",
                ExitCode::NoSeries,
            );
        }

        $initial = new PipelineState(
            inputDir: $resolvedInput,
            outputDir: $this->absolutePath($outputDir ?? 'output'),
            series: $series,
            rootContextText: $this->pipeline->rootContext($resolvedInput),
        );

        return $this->reportOutcome($this->analyze($initial, $options, $model));
    }

    /**
     * The offline notice goes out **before** any work starts and is not
     * conditional on `--verbose`: a reader must know that the reports they are
     * about to open contain no analysis at all.
     */
    private function announce(AnalyzeOptions $options, VisionModel $model, string $inputDir): void
    {
        if (!$model->isLive()) {
            $this->console->err(self::OFFLINE_NOTICE);
        }

        $this->log($options, "Scanning input directory: {$inputDir}");
    }

    /** Nothing was written, and the reason goes to stderr where a pipe cannot swallow it. */
    private function refuse(string $message, ExitCode $code): ExitCode
    {
        $this->console->err($message);

        return $code;
    }

    /** The happy path: log what is about to happen, then let the pipeline run. */
    private function analyze(PipelineState $initial, AnalyzeOptions $options, VisionModel $model): PipelineState
    {
        $this->log(
            $options,
            'Found ' . count($initial->series) . " series with {$initial->totalImages()} images total",
        );

        if ($initial->rootContextText !== null) {
            $this->log($options, 'Root context file loaded');
        }

        $this->log($options, "Starting agentic analysis pipeline (concurrency {$options->concurrency} requested; "
            . 'the workflow executor runs branches sequentially)...');

        $state = $this->pipeline->analyze($initial, $model);
        $this->log($options, 'Writing reports to output directory...');

        return $state;
    }

    private function reportOutcome(PipelineState $state): ExitCode
    {
        $this->console->out(
            "\nAnalysis complete!\n"
            . '  Series processed:  ' . count($state->seriesResults) . "\n"
            . "  Images analyzed:   {$state->successCount()} success, {$state->failureCount()} failed\n"
            . '  Reports written:   ' . count($state->reportPaths) . " files\n"
            . "  Output directory:  {$state->outputDir}\n",
        );

        if ($state->failureCount() > 0) {
            $this->console->err(
                "Warning: {$state->failureCount()} image(s) failed to analyze. "
                . "Check individual JSON files for details.\n",
            );

            return ExitCode::PartialFailure;
        }

        return ExitCode::Ok;
    }

    private function log(AnalyzeOptions $options, string $message): void
    {
        if ($options->verbose) {
            $this->console->err(self::LOG_PREFIX . $message . "\n");
        }
    }

    /**
     * Absolute, `.`/`..` collapsed — without touching the filesystem, because
     * the path may not exist yet (the output directory usually does not) and
     * `realpath()` returns false in that case.
     */
    private function absolutePath(string $path): string
    {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR)
            ? $path
            : (getcwd() ?: '.') . DIRECTORY_SEPARATOR . $path;

        $parts = [];
        foreach (explode(DIRECTORY_SEPARATOR, $absolute) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $segment;
        }

        return DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
    }
}
