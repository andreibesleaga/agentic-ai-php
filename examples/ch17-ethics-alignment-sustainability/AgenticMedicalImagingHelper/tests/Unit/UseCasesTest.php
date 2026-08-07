<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AggregateSeries;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeEvolution;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeImage;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FakeGeminiClient;
use PHPUnit\Framework\TestCase;

/**
 * The three use cases, against the fake port.
 *
 * They are thin by design, so what is asserted here is the *routing*: which
 * series id reaches which call, which context text is attached, and what happens
 * when there is nothing to work with.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — three use cases in one
 * file because they share the fake port; each behaviour is still its own test.
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — a test that assembles the
 * example's whole object graph exceeds a *production* coupling budget by
 * construction. The limit is enforced without exception on src/ and bin/.
 */
final class UseCasesTest extends TestCase
{
    private function contexts(?string $text = null): ClinicalContextReader
    {
        return new class ($text) implements ClinicalContextReader {
            /** @var list<string|null> */
            public array $reads = [];

            public function __construct(private readonly ?string $text)
            {
            }

            public function read(?string $path): ?string
            {
                $this->reads[] = $path;

                return $path === null ? null : $this->text;
            }
        };
    }

    // ── analyze-image ────────────────────────────────────────────────────

    public function testAnalyzeImageDelegatesToThePortAndReturnsItsResult(): void
    {
        $client = new FakeGeminiClient();
        $analysis = (new AnalyzeImage($client))(new ImageRef('/in/a.png', 'series_1'));

        self::assertSame('/in/a.png', $analysis->imagePath);
        self::assertSame('series_1', $analysis->seriesId);
        self::assertCount(1, $client->analyzeImageCalls);
        self::assertSame('/in/a.png', $client->analyzeImageCalls[0]->imagePath);
    }

    public function testAnalyzeImageReturnsAFailureAsDataRatherThanRaising(): void
    {
        $client = new FakeGeminiClient(
            analyzeImageFn: fn (ImageRef $image): ImageAnalysis => Builders::analysis(
                $image->imagePath,
                $image->seriesId,
                AnalysisStatus::Error,
            ),
        );

        $analysis = (new AnalyzeImage($client))(new ImageRef('/in/a.png', 'series_1'));

        self::assertFalse($analysis->isSuccess());
        self::assertSame('API failed', $analysis->errorMessage);
    }

    // ── aggregate-series ─────────────────────────────────────────────────

    public function testAggregateSeriesReturnsNothingWhenThereAreNoImageResults(): void
    {
        $client = new FakeGeminiClient();
        $state = new PipelineState('/in', '/out', [new Series('series_1', ['/in/a.png'])]);

        self::assertSame([], (new AggregateSeries($client, $this->contexts()))($state));
        self::assertSame([], $client->synthesizeSeriesCalls);
    }

    public function testAggregateSeriesCallsSynthesizeOncePerUniqueSeriesId(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out', [
            new Series('series_1', ['/in/a.png']),
            new Series('series_2', ['/in/c.png']),
        ]))->withImageResults([
            Builders::analysis('/in/a.png', 'series_1'),
            Builders::analysis('/in/b.png', 'series_1'),
            Builders::analysis('/in/c.png', 'series_2'),
        ]);

        $summaries = (new AggregateSeries($client, $this->contexts()))($state);

        self::assertCount(2, $summaries);
        self::assertCount(2, $client->synthesizeSeriesCalls);
        self::assertSame('series_1', $client->synthesizeSeriesCalls[0]['seriesId']);
        self::assertSame('series_2', $client->synthesizeSeriesCalls[1]['seriesId']);
    }

    public function testAggregateSeriesGroupsEveryImageOfOneSeriesTogether(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out', [new Series('series_1', ['/in/a.png', '/in/b.png'])]))
            ->withImageResults([
                Builders::analysis('/in/a.png', 'series_1'),
                Builders::analysis('/in/b.png', 'series_1'),
            ]);

        (new AggregateSeries($client, $this->contexts()))($state);

        self::assertCount(2, $client->synthesizeSeriesCalls[0]['analyses']);
    }

    public function testAggregateSeriesPassesTheContextFileContentsThrough(): void
    {
        $client = new FakeGeminiClient();
        $contexts = $this->contexts('history of hypertension');
        $state = (new PipelineState('/in', '/out', [
            new Series('series_1', ['/in/a.png'], '/in/series_1/context.txt'),
        ]))->withImageResults([Builders::analysis('/in/a.png', 'series_1')]);

        (new AggregateSeries($client, $contexts))($state);

        self::assertSame('history of hypertension', $client->synthesizeSeriesCalls[0]['context']);
        self::assertSame(['/in/series_1/context.txt'], $contexts->reads);
    }

    public function testAggregateSeriesPassesNoContextWhenTheSeriesHasNoNote(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out', [new Series('series_1', ['/in/a.png'])]))
            ->withImageResults([Builders::analysis('/in/a.png', 'series_1')]);

        (new AggregateSeries($client, $this->contexts('unused')))($state);

        self::assertNull($client->synthesizeSeriesCalls[0]['context']);
    }

    public function testAggregateSeriesProceedsWhenAnUnknownSeriesIdAppearsInTheResults(): void
    {
        // Defensive but real: a hand-assembled state can name a series that was
        // never scanned. The synthesis still runs, just without a context note.
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out'))
            ->withImageResults([Builders::analysis('/in/a.png', 'ghost_series')]);

        $summaries = (new AggregateSeries($client, $this->contexts('unused')))($state);

        self::assertCount(1, $summaries);
        self::assertSame('ghost_series', $summaries[0]->seriesId);
        self::assertNull($client->synthesizeSeriesCalls[0]['context']);
    }

    public function testAggregateSeriesReturnsSummariesInFirstSeenOrder(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out'))->withImageResults([
            Builders::analysis('/in/c.png', 'series_2'),
            Builders::analysis('/in/a.png', 'series_1'),
        ]);

        $summaries = (new AggregateSeries($client, $this->contexts()))($state);

        self::assertSame(['series_2', 'series_1'], array_map(
            static fn (SeriesSummary $s): string => $s->seriesId,
            $summaries,
        ));
    }

    // ── analyze-evolution ────────────────────────────────────────────────

    public function testAnalyzeEvolutionPassesEverySeriesSummaryAndTheRootContext(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out', rootContextText: 'patient notes'))
            ->withSeriesResults([Builders::summary('series_1'), Builders::summary('series_2')]);

        $evolution = (new AnalyzeEvolution($client))($state);

        self::assertCount(2, $client->analyzeEvolutionCalls[0]['summaries']);
        self::assertSame('patient notes', $client->analyzeEvolutionCalls[0]['context']);
        self::assertSame(ProgressionStatus::Stable, $evolution->progression);
    }

    public function testAnalyzeEvolutionPassesNoContextWhenThereIsNoRootNote(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out'))->withSeriesResults([Builders::summary('series_1')]);

        (new AnalyzeEvolution($client))($state);

        self::assertNull($client->analyzeEvolutionCalls[0]['context']);
    }

    public function testAnalyzeEvolutionReportsSingleSeriesForOneSummary(): void
    {
        $client = new FakeGeminiClient();
        $state = (new PipelineState('/in', '/out'))->withSeriesResults([Builders::summary('series_1')]);

        $evolution = (new AnalyzeEvolution($client))($state);

        self::assertSame(ProgressionStatus::SingleSeries, $evolution->progression);
    }

    public function testAnalyzeEvolutionStillRunsWithNoSummariesAtAll(): void
    {
        $client = new FakeGeminiClient();

        $evolution = (new AnalyzeEvolution($client))(new PipelineState('/in', '/out'));

        self::assertSame(ProgressionStatus::SingleSeries, $evolution->progression);
        self::assertSame([], $client->analyzeEvolutionCalls[0]['summaries']);
    }
}
