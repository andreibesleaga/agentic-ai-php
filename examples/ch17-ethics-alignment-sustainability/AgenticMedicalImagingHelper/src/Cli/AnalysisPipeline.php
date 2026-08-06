<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileScanner;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\GeminiAnalysisClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\ReportWriter;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\MedicalImagingAgent;

/**
 * Assembly: the one place where a {@see VisionModel} and a clock become a
 * running pipeline with real adapters attached.
 *
 * It exists so {@see RunAnalyze} can be about *exit codes and messages* and
 * nothing else. Everything that knows which concrete infrastructure this CLI
 * uses is here, in one readable list.
 */
final readonly class AnalysisPipeline
{
    public function __construct(
        private IsoTimestamp $clock,
        private FileScanner $scanner = new FileScanner(),
        private ReportWriter $writer = new ReportWriter(),
    ) {
    }

    /**
     * @param  list<string> $filterSeries
     * @return list<Series>
     */
    public function scan(string $inputDir, array $filterSeries): array
    {
        return $this->scanner->scan($inputDir, $filterSeries);
    }

    /**
     * The first `.txt` file sitting beside the series folders — patient-level
     * notes. Non-critical: an unreadable file means the run proceeds without it.
     */
    public function rootContext(string $inputDir): ?string
    {
        $names = @scandir($inputDir);
        if ($names === false) {
            return null;
        }

        $texts = array_values(array_filter(
            $names,
            static fn (string $name): bool => str_ends_with(strtolower($name), '.txt'),
        ));
        sort($texts, SORT_STRING);

        return (new FileClinicalContextReader())->read(
            $texts === [] ? null : $inputDir . DIRECTORY_SEPARATOR . $texts[0],
        );
    }

    /** Run the graph, then write every report, and record the paths written. */
    public function analyze(PipelineState $initial, VisionModel $model): PipelineState
    {
        $agent = new MedicalImagingAgent(
            new GeminiAnalysisClient($model, $this->clock),
            new FileClinicalContextReader(),
        );

        $state = $agent->run($initial);

        return $state->withReportPaths($this->writer->write($state));
    }
}
