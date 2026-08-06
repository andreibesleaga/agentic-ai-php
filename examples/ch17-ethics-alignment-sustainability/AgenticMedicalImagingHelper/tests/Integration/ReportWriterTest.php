<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\MarkdownReports;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\ReportWriter;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/** The files this project actually delivers. *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the delivered files are
 * this project's entire output; every property of them is asserted separately.
 */
final class ReportWriterTest extends TestCase
{
    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-report-');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function state(): PipelineState
    {
        return (new PipelineState('/in', $this->workspace->path('output')))
            ->withImageResults([
                Builders::analysis('/in/series_1/a.png', 'series_1'),
                Builders::analysis('/in/series_1/b.png', 'series_1', AnalysisStatus::Error),
            ])
            ->withSeriesResults([Builders::summary('series_1')])
            ->withEvolutionResult(Builders::temporal());
    }

    /** @return array<string, mixed> */
    private function readJson(string $relative): array
    {
        $decoded = json_decode(
            (string) file_get_contents($this->workspace->path('output', ...explode('/', $relative))),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function testItCreatesTheOutputDirectoryWhenItDoesNotExist(): void
    {
        (new ReportWriter())->write($this->state());

        self::assertDirectoryExists($this->workspace->path('output'));
    }

    public function testItWritesOnePerImageJsonFileInTheSeriesSubDirectory(): void
    {
        (new ReportWriter())->write($this->state());

        self::assertFileExists($this->workspace->path('output', 'series_1', 'a_analysis.json'));
        self::assertFileExists($this->workspace->path('output', 'series_1', 'b_analysis.json'));
    }

    public function testItWritesThePerSeriesMarkdownSummary(): void
    {
        (new ReportWriter())->write($this->state());
        $markdown = (string) file_get_contents($this->workspace->path('output', 'series_1', 'series_summary.md'));

        self::assertStringContainsString('# Series Analysis: series_1', $markdown);
        self::assertStringContainsString(Disclaimer::TEXT, $markdown);
    }

    public function testItWritesBothEvolutionArtefactsWhenThereIsAnEvolutionResult(): void
    {
        (new ReportWriter())->write($this->state());

        self::assertFileExists($this->workspace->path('output', 'evolution_analysis.json'));
        self::assertFileExists($this->workspace->path('output', 'combined_diagnostic_report.md'));
    }

    public function testItWritesNoEvolutionArtefactsWhenThereIsNoResult(): void
    {
        $written = (new ReportWriter())->write(
            (new PipelineState('/in', $this->workspace->path('output')))
                ->withSeriesResults([Builders::summary('series_1')]),
        );

        self::assertCount(1, $written);
        self::assertFileDoesNotExist($this->workspace->path('output', 'evolution_analysis.json'));
    }

    public function testItReturnsEveryPathItWroteInOrder(): void
    {
        $written = (new ReportWriter())->write($this->state());

        self::assertCount(5, $written);
        self::assertStringEndsWith('a_analysis.json', $written[0]);
        self::assertStringEndsWith('b_analysis.json', $written[1]);
        self::assertStringEndsWith('series_summary.md', $written[2]);
        self::assertStringEndsWith('evolution_analysis.json', $written[3]);
        self::assertStringEndsWith('combined_diagnostic_report.md', $written[4]);
        foreach ($written as $path) {
            self::assertFileExists($path);
        }
    }

    public function testTheJsonKeysAreCamelCaseAndAbsentFieldsAreOmitted(): void
    {
        (new ReportWriter())->write($this->state());
        $payload = $this->readJson('series_1/b_analysis.json');

        self::assertArrayHasKey('imagePath', $payload);
        self::assertArrayHasKey('seriesId', $payload);
        self::assertArrayHasKey('errorMessage', $payload);
        self::assertArrayNotHasKey('modality', $payload);
        self::assertArrayNotHasKey('rawResponse', $payload);
        self::assertArrayNotHasKey('image_path', $payload);
    }

    public function testEnumsSerialiseAsTheirPublishedStringValues(): void
    {
        (new ReportWriter())->write($this->state());

        self::assertSame('success', $this->readJson('series_1/a_analysis.json')['status']);
        self::assertSame('error', $this->readJson('series_1/b_analysis.json')['status']);
        self::assertSame('Good', $this->readJson('series_1/a_analysis.json')['quality']);
        self::assertSame('SingleSeries', $this->readJson('evolution_analysis.json')['progression']);
    }

    public function testEveryJsonFileCarriesTheDisclaimer(): void
    {
        (new ReportWriter())->write($this->state());

        foreach (['series_1/a_analysis.json', 'series_1/b_analysis.json', 'evolution_analysis.json'] as $file) {
            self::assertSame(Disclaimer::TEXT, $this->readJson($file)['disclaimer']);
        }
    }

    public function testTheJsonIsPrettyPrintedWithUnescapedSlashesAndUnicode(): void
    {
        (new ReportWriter())->write($this->state());
        $raw = (string) file_get_contents($this->workspace->path('output', 'series_1', 'a_analysis.json'));

        self::assertStringContainsString("\n    \"seriesId\"", $raw);
        self::assertStringNotContainsString('\\/', $raw);
        self::assertStringContainsString('⚠️', $raw);
    }

    // ── the Markdown templates ───────────────────────────────────────────

    public function testTheSeriesReportRendersYesWhenAContextNoteWasUsed(): void
    {
        $markdown = (new MarkdownReports())->series(Builders::summary('series_1', textContextUsed: true));

        self::assertStringContainsString('**Context file used**: Yes', $markdown);
    }

    public function testTheSeriesReportRendersNoWhenNoContextNoteWasUsed(): void
    {
        $markdown = (new MarkdownReports())->series(Builders::summary('series_1'));

        self::assertStringContainsString('**Context file used**: No', $markdown);
    }

    public function testTheSeriesReportFallsBackWhenEveryListIsEmpty(): void
    {
        $markdown = (new MarkdownReports())->series(new SeriesSummary(
            seriesId: 'series_1',
            imageCount: 1,
            successCount: 1,
            failureCount: 0,
            consistentFindings: [],
            discrepancies: [],
            primaryDiagnosis: 'Normal',
            differentialDiagnoses: [],
            confidenceLevel: 'Medium',
            textContextUsed: false,
            report: 'body',
            processedAt: FrozenClock::FIXED_NOW,
        ));

        self::assertStringContainsString("## Differential Diagnoses\n_None noted_", $markdown);
        self::assertStringContainsString(
            "## Consistent Findings Across All Views\n_No consistent findings extracted_",
            $markdown,
        );
        self::assertStringContainsString("## Discrepancies Between Views\n_None noted_", $markdown);
    }

    public function testTheSeriesReportNumbersDifferentialsAndBulletsTheRest(): void
    {
        $markdown = (new MarkdownReports())->series(new SeriesSummary(
            seriesId: 'series_1',
            imageCount: 1,
            successCount: 1,
            failureCount: 0,
            consistentFindings: ['f1', 'f2'],
            discrepancies: ['d1'],
            primaryDiagnosis: 'Normal',
            differentialDiagnoses: ['x', 'y'],
            confidenceLevel: 'Medium',
            textContextUsed: false,
            report: 'body',
            processedAt: FrozenClock::FIXED_NOW,
        ));

        self::assertStringContainsString("1. x\n2. y", $markdown);
        self::assertStringContainsString("- f1\n- f2", $markdown);
        self::assertStringContainsString("## Discrepancies Between Views\n- d1", $markdown);
    }

    public function testTheSeriesReportShowsTheImageTally(): void
    {
        $markdown = (new MarkdownReports())->series(Builders::summary('series_1'));

        self::assertStringContainsString('**Images**: 1 submitted, 1 successfully analyzed, 0 failed', $markdown);
    }

    public function testTheCombinedReportFallsBackWhenThereAreNoRecommendations(): void
    {
        $markdown = (new MarkdownReports())->combined(Builders::temporal());

        self::assertStringContainsString("## Treatment Recommendations\n_See full report above_", $markdown);
    }

    public function testTheCombinedReportListsTheSeriesItCompared(): void
    {
        $markdown = (new MarkdownReports())->combined(
            Builders::temporal(ProgressionStatus::Stable, ['series_1', 'series_2']),
        );

        self::assertStringContainsString('**Series analyzed**: 2 (series_1, series_2)', $markdown);
        self::assertStringContainsString('**Overall progression**: Stable', $markdown);
    }

    public function testAReportBodyContainingAPercentSignSurvivesIntact(): void
    {
        // `strtr`, not `sprintf`: a model response is not a format string.
        $summary = new SeriesSummary(
            seriesId: 's',
            imageCount: 1,
            successCount: 1,
            failureCount: 0,
            consistentFindings: [],
            discrepancies: [],
            primaryDiagnosis: 'Normal',
            differentialDiagnoses: [],
            confidenceLevel: 'Medium',
            textContextUsed: false,
            report: 'Ejection fraction 55% (100%s of normal)',
            processedAt: FrozenClock::FIXED_NOW,
        );

        self::assertStringContainsString(
            'Ejection fraction 55% (100%s of normal)',
            (new MarkdownReports())->series($summary),
        );
    }

    public function testBothReportsEndWithANewline(): void
    {
        $markdown = new MarkdownReports();

        self::assertStringEndsWith("\n", $markdown->series(Builders::summary('s')));
        self::assertStringEndsWith("\n", $markdown->combined(Builders::temporal()));
    }

    public function testTheEvolutionJsonKeepsItsEmptyCollections(): void
    {
        (new ReportWriter())->write(
            (new PipelineState('/in', $this->workspace->path('output')))
                ->withEvolutionResult(new TemporalAnalysis(
                    seriesCount: 0,
                    seriesIds: [],
                    progression: ProgressionStatus::Inconclusive,
                    trends: [],
                    forecastedEvolution: '',
                    treatmentRecommendations: [],
                    combinedReport: '',
                    processedAt: FrozenClock::FIXED_NOW,
                )),
        );

        $payload = $this->readJson('evolution_analysis.json');

        self::assertSame([], $payload['seriesIds']);
        self::assertSame([], $payload['trends']);
        self::assertSame('', $payload['forecastedEvolution']);
    }
}
