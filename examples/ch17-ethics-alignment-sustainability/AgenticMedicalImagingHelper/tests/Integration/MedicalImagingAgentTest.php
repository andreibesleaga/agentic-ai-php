<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\MedicalImagingAgent;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\MedicalImagingWorkflow;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FakeGeminiClient;
use PHPUnit\Framework\TestCase;

/**
 * The graph adapter: fan-out, fan-in, and every edge case the topology has to
 * survive.
 *
 * The fan-out is a NeuronAI `ParallelEvent`; its branches are run by the default
 * sequential executor, so branch results arrive in scan order. Several of the
 * assertions below depend on exactly that, which is why the ordering is stated
 * rather than assumed.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the graph has many edge
 * cases (empty fan-out, one failing branch, ordering) and each is named.
 */
final class MedicalImagingAgentTest extends TestCase
{
    private function contexts(?string $text = null): ClinicalContextReader
    {
        return new readonly class ($text) implements ClinicalContextReader {
            public function __construct(private ?string $text)
            {
            }

            public function read(?string $path): ?string
            {
                return $path === null ? null : $this->text;
            }
        };
    }

    private function agent(FakeGeminiClient $client, ?string $context = null): MedicalImagingAgent
    {
        return new MedicalImagingAgent($client, $this->contexts($context));
    }

    /** @param list<Series> $series */
    private function state(array $series, ?string $rootContext = null): PipelineState
    {
        return new PipelineState('/in', '/out', $series, rootContextText: $rootContext);
    }

    public function testItRunsEveryStageAndReturnsAPopulatedState(): void
    {
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([new Series('series_1', ['/in/a.png'])]));

        self::assertCount(1, $final->imageResults);
        self::assertCount(1, $final->seriesResults);
        self::assertNotNull($final->evolutionResult);
        self::assertSame(ProgressionStatus::SingleSeries, $final->evolutionResult->progression);
    }

    public function testItFansOutOneBranchPerImageAcrossEverySeries(): void
    {
        $client = new FakeGeminiClient();
        $this->agent($client)->run($this->state([
            new Series('series_1', ['/in/a.png', '/in/b.png']),
            new Series('series_2', ['/in/c.png']),
        ]));

        self::assertCount(3, $client->analyzeImageCalls);
        self::assertSame(
            ['/in/a.png', '/in/b.png', '/in/c.png'],
            array_map(static fn (ImageRef $r): string => $r->imagePath, $client->analyzeImageCalls),
        );
        self::assertSame(
            ['series_1', 'series_1', 'series_2'],
            array_map(static fn (ImageRef $r): string => $r->seriesId, $client->analyzeImageCalls),
        );
    }

    public function testTheFanInPreservesBranchOrder(): void
    {
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([
            new Series('series_1', ['/in/a.png', '/in/b.png', '/in/c.png']),
        ]));

        self::assertSame(
            ['/in/a.png', '/in/b.png', '/in/c.png'],
            array_map(static fn (ImageAnalysis $a): string => $a->imagePath, $final->imageResults),
        );
    }

    public function testItSynthesisesOncePerSeries(): void
    {
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([
            new Series('series_1', ['/in/a.png', '/in/b.png']),
            new Series('series_2', ['/in/c.png']),
        ]));

        self::assertCount(2, $client->synthesizeSeriesCalls);
        self::assertCount(2, $final->seriesResults);
        self::assertCount(2, $client->synthesizeSeriesCalls[0]['analyses']);
        self::assertCount(1, $client->synthesizeSeriesCalls[1]['analyses']);
    }

    public function testItComparesEverySeriesSummaryExactlyOnce(): void
    {
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([
            new Series('series_1', ['/in/a.png']),
            new Series('series_2', ['/in/b.png']),
        ]));

        self::assertCount(1, $client->analyzeEvolutionCalls);
        self::assertCount(2, $client->analyzeEvolutionCalls[0]['summaries']);
        self::assertNotNull($final->evolutionResult);
        self::assertSame(ProgressionStatus::Stable, $final->evolutionResult->progression);
    }

    public function testTheRootContextReachesTheEvolutionStep(): void
    {
        $client = new FakeGeminiClient();
        $this->agent($client)->run($this->state([new Series('series_1', ['/in/a.png'])], 'patient notes'));

        self::assertSame('patient notes', $client->analyzeEvolutionCalls[0]['context']);
    }

    public function testTheSeriesContextNoteReachesTheSynthesisStep(): void
    {
        $client = new FakeGeminiClient();
        $this->agent($client, 'series notes')->run($this->state([
            new Series('series_1', ['/in/a.png'], '/in/series_1/context.txt'),
        ]));

        self::assertSame('series notes', $client->synthesizeSeriesCalls[0]['context']);
    }

    public function testNoImagesStillReachesAggregationAndEvolution(): void
    {
        // An empty fan-out must not terminate the graph early: a run that found
        // nothing still has to produce a report saying so.
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([new Series('series_1', [])]));

        self::assertSame([], $final->imageResults);
        self::assertSame([], $final->seriesResults);
        self::assertSame([], $client->analyzeImageCalls);
        self::assertNotNull($final->evolutionResult);
        self::assertCount(1, $client->analyzeEvolutionCalls);
    }

    public function testNoSeriesAtAllStillReachesEvolution(): void
    {
        $client = new FakeGeminiClient();
        $final = $this->agent($client)->run($this->state([]));

        self::assertNotNull($final->evolutionResult);
        self::assertSame([], $final->seriesResults);
    }

    public function testOneFailingImageDoesNotStopTheOthers(): void
    {
        $client = new FakeGeminiClient(
            analyzeImageFn: fn (ImageRef $image): ImageAnalysis => Builders::analysis(
                $image->imagePath,
                $image->seriesId,
                $image->imagePath === '/in/b.png' ? AnalysisStatus::Error : AnalysisStatus::Success,
            ),
        );

        $final = $this->agent($client)->run($this->state([
            new Series('series_1', ['/in/a.png', '/in/b.png', '/in/c.png']),
        ]));

        self::assertCount(3, $final->imageResults);
        self::assertSame(2, $final->successCount());
        self::assertSame(1, $final->failureCount());
        self::assertCount(1, $final->seriesResults);
    }

    public function testTheInitialStateFieldsSurviveTheRun(): void
    {
        $final = $this->agent(new FakeGeminiClient())
            ->run($this->state([new Series('series_1', ['/in/a.png'])], 'notes'));

        self::assertSame('/in', $final->inputDir);
        self::assertSame('/out', $final->outputDir);
        self::assertSame('notes', $final->rootContextText);
        self::assertCount(1, $final->series);
    }

    public function testTheWorkflowIdIsFixedRatherThanGenerated(): void
    {
        // Determinism: nothing in this example resumes, and a `uniqid()` in the
        // workflow id would put the wall clock into the test output.
        self::assertSame('ch17-medical-imaging', MedicalImagingWorkflow::WORKFLOW_ID);
    }

    public function testTwoRunsOverTheSameInputProduceTheSameResults(): void
    {
        $first = $this->agent(new FakeGeminiClient())
            ->run($this->state([new Series('series_1', ['/in/a.png', '/in/b.png'])]));
        $second = $this->agent(new FakeGeminiClient())
            ->run($this->state([new Series('series_1', ['/in/a.png', '/in/b.png'])]));

        self::assertEquals($first, $second);
    }
}
