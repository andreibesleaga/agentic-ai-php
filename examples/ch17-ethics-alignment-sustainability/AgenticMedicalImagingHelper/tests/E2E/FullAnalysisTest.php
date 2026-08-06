<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\E2E;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalysisPipeline;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalyzeOptions;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Console;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ExitCode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\RunAnalyze;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\BufferedOutput;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\ScriptedVisionModel;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/**
 * The whole command, from a directory of real PNG bytes to a directory of real
 * report files — everything except the network.
 *
 * These are the TypeScript suite's `tests/e2e/full-analysis.test.ts` scenarios,
 * scenario for scenario.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — eight ported scenarios, one
 * behaviour asserted per test.
 *
 * @SuppressWarnings("PHPMD.ExcessiveClassLength")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — the ported scenarios
 * belong together; splitting them would lose the mapping to the TS suite.
 */
final class FullAnalysisTest extends TestCase
{
    private Workspace $workspace;
    private BufferedOutput $stdout;
    private BufferedOutput $stderr;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-e2e-');
        $this->stdout = new BufferedOutput();
        $this->stderr = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function analyze(?AnalyzeOptions $options = null, ?VisionModel $model = null): ExitCode
    {
        $runner = new RunAnalyze(
            new Console($this->stdout, $this->stderr),
            new AnalysisPipeline(new IsoTimestamp(new FrozenClock())),
        );

        return $runner->run(
            $this->workspace->path('input'),
            $this->workspace->path('output'),
            $options ?? new AnalyzeOptions(),
            $model ?? new OfflineVisionModel(),
        );
    }

    /** @return array<string, mixed> */
    private function readJson(string ...$segments): array
    {
        $decoded = json_decode(
            (string) file_get_contents($this->workspace->path('output', ...$segments)),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function readText(string ...$segments): string
    {
        return (string) file_get_contents($this->workspace->path('output', ...$segments));
    }

    // ── Scenario 1: one series, several images ───────────────────────────

    public function testItWritesOnePerImageJsonForEveryImage(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_1/test_image_2.png');

        self::assertSame(ExitCode::Ok, $this->analyze());
        self::assertFileExists($this->workspace->path('output', 'series_1', 'test_image_1_analysis.json'));
        self::assertFileExists($this->workspace->path('output', 'series_1', 'test_image_2_analysis.json'));
    }

    public function testItWritesASeriesSummaryCarryingTheIdAndTheDisclaimer(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        $markdown = $this->readText('series_1', 'series_summary.md');

        self::assertStringContainsString('# Series Analysis: series_1', $markdown);
        self::assertStringContainsString(Disclaimer::TEXT, $markdown);
    }

    public function testOneSeriesProducesASingleSeriesEvolutionReport(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        self::assertSame('SingleSeries', $this->readJson('evolution_analysis.json')['progression']);
        self::assertStringContainsString(
            'Only one series available',
            $this->readJson('evolution_analysis.json')['forecastedEvolution'],
        );
    }

    // ── Scenario 2: several series, a real temporal comparison ───────────

    public function testTwoSeriesProduceFourJsonFilesInTheRightSubDirectories(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_1/test_image_2.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_2.png');

        self::assertSame(ExitCode::Ok, $this->analyze());
        self::assertSame([
            'combined_diagnostic_report.md',
            'evolution_analysis.json',
            'series_1/series_summary.md',
            'series_1/test_image_1_analysis.json',
            'series_1/test_image_2_analysis.json',
            'series_2/series_summary.md',
            'series_2/test_image_1_analysis.json',
            'series_2/test_image_2_analysis.json',
        ], $this->workspace->files('output'));
    }

    public function testTwoSeriesAreNotReportedAsASingleSeries(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->analyze();

        $payload = $this->readJson('evolution_analysis.json');

        self::assertSame(2, $payload['seriesCount']);
        self::assertNotSame('SingleSeries', $payload['progression']);
        self::assertSame(['series_1', 'series_2'], $payload['seriesIds']);
    }

    public function testTheCombinedReportNamesBothSeries(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->analyze();

        $markdown = $this->readText('combined_diagnostic_report.md');

        self::assertStringContainsString('**Series analyzed**: 2 (series_1, series_2)', $markdown);
        self::assertStringContainsString('# Combined Diagnostic Report', $markdown);
    }

    // ── Scenario 3: context-file injection ───────────────────────────────

    public function testAContextFileIsPassedToTheSynthesisAndRecordedInTheSummary(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writeText('input/series_1/context.txt', 'Known history of asthma.');

        $model = new ScriptedVisionModel('Primary: Placeholder');
        $this->analyze(model: $model);

        $prompts = array_column($model->calls, 'prompt');
        $seriesPrompts = array_filter($prompts, static fn (string $p): bool => str_contains($p, '<context>'));

        self::assertNotEmpty($seriesPrompts);
        self::assertStringContainsString('Known history of asthma.', implode('', $seriesPrompts));
        self::assertStringContainsString(
            '**Context file used**: Yes',
            $this->readText('series_1', 'series_summary.md'),
        );
    }

    public function testAMissingContextFileIsRecordedAsNotUsed(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        self::assertStringContainsString(
            '**Context file used**: No',
            $this->readText('series_1', 'series_summary.md'),
        );
    }

    public function testARootLevelContextFileIsLoadedForTheEvolutionStep(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->workspace->writeText('input/patient_notes.txt', 'Patient-level notes for the timeline.');

        $model = new ScriptedVisionModel('stable');
        $this->analyze(model: $model);

        $prompts = implode("\n", array_column($model->calls, 'prompt'));

        self::assertStringContainsString('user-provided context', $prompts);
        self::assertStringContainsString('Patient-level notes for the timeline.', $prompts);
    }

    // ── Scenario 4: graceful degradation ─────────────────────────────────

    public function testAnUnreadableImageIsMarkedFailedWhileTheOthersSucceed(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writeText('input/series_1/broken.png', 'not a png at all');

        self::assertSame(ExitCode::PartialFailure, $this->analyze());
        self::assertSame('error', $this->readJson('series_1', 'broken_analysis.json')['status']);
        self::assertSame('success', $this->readJson('series_1', 'test_image_1_analysis.json')['status']);
    }

    public function testAPartialFailureStillWritesTheSeriesSummary(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writeText('input/series_1/broken.png', 'not a png at all');
        $this->analyze();

        $markdown = $this->readText('series_1', 'series_summary.md');

        self::assertStringContainsString('**Images**: 2 submitted, 1 successfully analyzed, 1 failed', $markdown);
    }

    public function testAFailedImageJsonStillCarriesTheDisclaimer(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writeText('input/series_1/broken.png', 'not a png at all');
        $this->analyze();

        $payload = $this->readJson('series_1', 'broken_analysis.json');

        self::assertSame(Disclaimer::TEXT, $payload['disclaimer']);
        self::assertArrayHasKey('errorMessage', $payload);
    }

    public function testAPartialFailureWarnsOnStderr(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writeText('input/series_1/broken.png', 'not a png at all');
        $this->analyze();

        self::assertStringContainsString('Warning: 1 image(s) failed to analyze', $this->stderr->text());
    }

    // ── Scenario 7: the --series filter ──────────────────────────────────

    public function testTheSeriesFilterProcessesOnlyTheNamedSeries(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');

        $this->analyze(new AnalyzeOptions(series: ['series_2']));

        self::assertDirectoryDoesNotExist($this->workspace->path('output', 'series_1'));
        self::assertFileExists($this->workspace->path('output', 'series_2', 'series_summary.md'));
    }

    public function testTheSeriesFilterAlsoLimitsTheEvolutionAnalysis(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');

        $this->analyze(new AnalyzeOptions(series: ['series_2']));

        self::assertSame(['series_2'], $this->readJson('evolution_analysis.json')['seriesIds']);
        self::assertSame('SingleSeries', $this->readJson('evolution_analysis.json')['progression']);
    }

    // ── Scenario 8: the disclaimer, everywhere ───────────────────────────

    public function testEveryJsonOutputFileCarriesANonEmptyDisclaimer(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->analyze();

        $jsonFiles = array_filter(
            $this->workspace->files('output'),
            static fn (string $name): bool => str_ends_with($name, '.json'),
        );

        self::assertCount(3, $jsonFiles);
        foreach ($jsonFiles as $name) {
            $payload = $this->readJson(...explode('/', $name));
            self::assertSame(Disclaimer::TEXT, $payload['disclaimer'], $name);
        }
    }

    public function testEveryMarkdownOutputFileMentionsEducationalUse(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->analyze();

        $markdownFiles = array_filter(
            $this->workspace->files('output'),
            static fn (string $name): bool => str_ends_with($name, '.md'),
        );

        self::assertCount(3, $markdownFiles);
        foreach ($markdownFiles as $name) {
            self::assertStringContainsString('educational', $this->readText(...explode('/', $name)), $name);
        }
    }

    // ── The offline promise ──────────────────────────────────────────────

    public function testTheOfflineReportsAreMarkedAsPlaceholders(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        $markdown = $this->readText('series_1', 'series_summary.md');

        self::assertStringContainsString('offline placeholder', $markdown);
        self::assertStringContainsString('no model was called', $markdown);
    }

    public function testAnOfflineRunNamesNoModalityAnywhere(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        $payload = $this->readJson('series_1', 'test_image_1_analysis.json');

        self::assertArrayNotHasKey('modality', $payload);
        self::assertStringContainsString('not determined offline', $payload['rawResponse']);
    }

    public function testAnOfflineRunPrintsTheLoudNoticeOnStderr(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        self::assertStringContainsString(
            'No GOOGLE_API_KEY (or GEMINI_API_KEY) set — running OFFLINE.',
            $this->stderr->text(),
        );
        self::assertStringContainsString(
            'Reports will contain a fixed placeholder, not an analysis of your images.',
            $this->stderr->text(),
        );
    }

    public function testALiveModelPrintsNoOfflineNotice(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze(model: new ScriptedVisionModel('Primary: Something', live: true));

        self::assertStringNotContainsString('running OFFLINE', $this->stderr->text());
    }

    public function testTheSummaryBlockGoesToStdoutAndCountsEverything(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->analyze();

        self::assertStringContainsString('Analysis complete!', $this->stdout->text());
        self::assertStringContainsString('Series processed:  2', $this->stdout->text());
        self::assertStringContainsString('Images analyzed:   2 success, 0 failed', $this->stdout->text());
        self::assertStringContainsString('Reports written:   6 files', $this->stdout->text());
    }

    // ── Exit codes ───────────────────────────────────────────────────────

    public function testAMissingInputDirectoryExitsTwoAndWritesNothing(): void
    {
        self::assertSame(ExitCode::InputUnreadable, $this->analyze());
        self::assertStringContainsString('Error scanning input:', $this->stderr->text());
        self::assertDirectoryDoesNotExist($this->workspace->path('output'));
    }

    public function testAnInputDirectoryWithNoSeriesExitsThree(): void
    {
        $this->workspace->makeDir('input');
        $this->workspace->writeText('input/stray.txt', 'no images here');

        self::assertSame(ExitCode::NoSeries, $this->analyze());
        self::assertStringContainsString('No image series found in:', $this->stderr->text());
        self::assertStringContainsString('.png/.jpg/.jpeg', $this->stderr->text());
    }

    public function testVerboseLogsProgressToStderr(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze(new AnalyzeOptions(verbose: true));

        self::assertStringContainsString('[medical-imaging] Scanning input directory:', $this->stderr->text());
        self::assertStringContainsString('[medical-imaging] Found 1 series with 1 images', $this->stderr->text());
        self::assertStringContainsString('[medical-imaging] Writing reports', $this->stderr->text());
    }

    public function testItIsQuietByDefault(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();

        self::assertStringNotContainsString('[medical-imaging]', $this->stderr->text());
    }

    public function testTwoIdenticalRunsProduceIdenticalFiles(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->analyze();
        $first = $this->readText('series_1', 'series_summary.md');

        $this->analyze();

        self::assertSame($first, $this->readText('series_1', 'series_summary.md'));
    }
}
