<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ClinicalContext;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\GeminiAnalysisClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePreparer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\PromptLibrary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\RaisingVisionModel;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\ScriptedVisionModel;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/**
 * The use-case seam over a scripted transport: what a model reply turns into,
 * and — more importantly — what a *failure* turns into.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.ExcessiveClassLength")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — three client operations
 * plus image preparation and the clock, one behaviour per test; splitting them
 * would hide that they all share a single seam.
 */
final class GeminiAnalysisClientTest extends TestCase
{
    private const string GOOD_RESPONSE = "### 1. Image Type & Region\nModality: CT of the abdomen\n\n"
        . "### 2. Key Findings\n- Mild hepatic steatosis\n- No free fluid\n\n"
        . "### 3. Diagnostic Assessment\nPrimary: Fatty liver\n\n"
        . "### 4. Patient-Friendly Explanation\nYour liver has some extra fat.\n";

    private Workspace $workspace;
    private string $imagePath;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-client-');
        $this->imagePath = $this->workspace->writePng('series_1/test_image_1.png');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function client(VisionModel $model): GeminiAnalysisClient
    {
        return new GeminiAnalysisClient($model, new IsoTimestamp(new FrozenClock()));
    }

    private function ref(): ImageRef
    {
        return new ImageRef($this->imagePath, 'series_1');
    }

    // ── analyzeImage ─────────────────────────────────────────────────────

    public function testItReturnsASuccessfulAnalysisForAValidResponse(): void
    {
        $analysis = $this->client(new ScriptedVisionModel(self::GOOD_RESPONSE))->analyzeImage($this->ref());

        self::assertTrue($analysis->isSuccess());
        self::assertSame($this->imagePath, $analysis->imagePath);
        self::assertSame('series_1', $analysis->seriesId);
        self::assertSame(FrozenClock::FIXED_NOW, $analysis->processedAt);
        self::assertSame(Disclaimer::TEXT, $analysis->disclaimer);
    }

    public function testItExtractsModalityFindingsAndSummary(): void
    {
        $analysis = $this->client(new ScriptedVisionModel(self::GOOD_RESPONSE))->analyzeImage($this->ref());

        self::assertSame('CT', $analysis->modality);
        self::assertSame(['Mild hepatic steatosis', 'No free fluid'], $analysis->findings);
        self::assertSame('Your liver has some extra fat.', $analysis->summary);
        self::assertSame(self::GOOD_RESPONSE, $analysis->rawResponse);
    }

    public function testItSendsTheImagePromptWithAnInlineImagePart(): void
    {
        $model = new ScriptedVisionModel(self::GOOD_RESPONSE);
        $this->client($model)->analyzeImage($this->ref());

        self::assertSame(1, $model->callCount());
        self::assertSame(PromptLibrary::IMAGE_ANALYSIS_PROMPT, $model->calls[0]['prompt']);
        self::assertNotNull($model->calls[0]['image']);
        self::assertSame('image/png', $model->calls[0]['image']->mimeType);
        self::assertStringStartsWith("\x89PNG", $model->calls[0]['image']->data);
    }

    public function testAnUnreadableImageBecomesAStatusErrorNotAnException(): void
    {
        $analysis = $this->client(new ScriptedVisionModel(self::GOOD_RESPONSE))
            ->analyzeImage(new ImageRef($this->workspace->path('missing.png'), 'series_1'));

        self::assertFalse($analysis->isSuccess());
        self::assertNotNull($analysis->errorMessage);
        self::assertStringContainsString('Image not found', $analysis->errorMessage);
        self::assertSame(Disclaimer::TEXT, $analysis->disclaimer);
    }

    public function testAThrowingModelBecomesAStatusErrorNotAnException(): void
    {
        $analysis = $this->client(new RaisingVisionModel('API timeout'))->analyzeImage($this->ref());

        self::assertFalse($analysis->isSuccess());
        self::assertSame('API timeout', $analysis->errorMessage);
    }

    public function testAResponseWithNoRecognisedSectionsYieldsNoExtractedFields(): void
    {
        $analysis = $this->client(new ScriptedVisionModel('I am sorry, I cannot help.'))
            ->analyzeImage($this->ref());

        self::assertTrue($analysis->isSuccess());
        self::assertNull($analysis->modality);
        self::assertSame([], $analysis->findings);
        self::assertNull($analysis->summary);
    }

    // ── synthesizeSeries ─────────────────────────────────────────────────

    public function testItReturnsASummaryCarryingTheModelReport(): void
    {
        $summary = $this->client(new ScriptedVisionModel('Primary: Fatty liver'))
            ->synthesizeSeries('series_1', [Builders::analysis('/in/a.png', 'series_1')], null);

        self::assertSame('series_1', $summary->seriesId);
        self::assertSame('Primary: Fatty liver', $summary->report);
        self::assertSame('Fatty liver', $summary->primaryDiagnosis);
        self::assertSame(GeminiAnalysisClient::DEFAULT_CONFIDENCE, $summary->confidenceLevel);
        self::assertSame('Medium', $summary->confidenceLevel);
    }

    public function testItCountsSuccessesAndFailuresSeparately(): void
    {
        $summary = $this->client(new ScriptedVisionModel('report'))->synthesizeSeries('series_1', [
            Builders::analysis('/in/a.png', 'series_1'),
            Builders::analysis(
                '/in/b.png',
                'series_1',
                \AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus::Error,
            ),
            Builders::analysis('/in/c.png', 'series_1'),
        ], null);

        self::assertSame(3, $summary->imageCount);
        self::assertSame(2, $summary->successCount);
        self::assertSame(1, $summary->failureCount);
    }

    public function testOnlySuccessfulAnalysesReachThePrompt(): void
    {
        $model = new ScriptedVisionModel('report');
        $this->client($model)->synthesizeSeries('series_1', [
            Builders::analysis('/in/a.png', 'series_1'),
            Builders::analysis(
                '/in/b.png',
                'series_1',
                \AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus::Error,
            ),
        ], null);

        self::assertStringContainsString('**Image 1** (/in/a.png)', $model->lastPrompt());
        self::assertStringNotContainsString('/in/b.png', $model->lastPrompt());
    }

    public function testItWrapsTheContextNoteInContextTags(): void
    {
        $model = new ScriptedVisionModel('report');
        $this->client($model)->synthesizeSeries('series_1', [], 'history of hypertension');

        self::assertStringContainsString(
            "\n<context>\nhistory of hypertension\n</context>\n",
            $model->lastPrompt(),
        );
    }

    public function testItTruncatesTheContextNoteToThePublishedLimit(): void
    {
        $model = new ScriptedVisionModel('report');
        $this->client($model)->synthesizeSeries('series_1', [], str_repeat('X', 5000));

        self::assertSame(ClinicalContext::MAX_LENGTH, substr_count($model->lastPrompt(), 'X'));
    }

    public function testItMarksTheContextAsUsedOnlyWhenThereIsOne(): void
    {
        $client = $this->client(new ScriptedVisionModel('report'));

        self::assertTrue($client->synthesizeSeries('s', [], 'notes')->textContextUsed);
        self::assertFalse($client->synthesizeSeries('s', [], null)->textContextUsed);
        self::assertFalse($client->synthesizeSeries('s', [], '')->textContextUsed);
    }

    public function testAFailedSynthesisBecomesAReviewableSentenceInTheReport(): void
    {
        $summary = $this->client(new RaisingVisionModel('502 Bad Gateway'))
            ->synthesizeSeries('series_1', [Builders::analysis('/in/a.png', 'series_1')], null);

        self::assertSame('Series synthesis failed: 502 Bad Gateway', $summary->report);
        self::assertSame(Disclaimer::TEXT, $summary->disclaimer);
        self::assertSame('See full report', $summary->primaryDiagnosis);
    }

    // ── analyzeEvolution ─────────────────────────────────────────────────

    public function testASingleSeriesShortCircuitsWithoutCallingTheModel(): void
    {
        $model = new ScriptedVisionModel('unused');
        $evolution = $this->client($model)->analyzeEvolution([Builders::summary('series_1')], null);

        self::assertSame(0, $model->callCount());
        self::assertSame(ProgressionStatus::SingleSeries, $evolution->progression);
        self::assertSame(
            'Only one series available — temporal analysis requires multiple sessions.',
            $evolution->forecastedEvolution,
        );
    }

    public function testTwoSeriesAreComparedByTheModel(): void
    {
        $model = new ScriptedVisionModel('Findings are stable across sessions.');
        $evolution = $this->client($model)->analyzeEvolution(
            [Builders::summary('series_1'), Builders::summary('series_2')],
            null,
        );

        self::assertSame(1, $model->callCount());
        self::assertSame(2, $evolution->seriesCount);
        self::assertSame(['series_1', 'series_2'], $evolution->seriesIds);
        self::assertSame(ProgressionStatus::Stable, $evolution->progression);
        self::assertStringContainsString('**Series 1: series_1**', $model->lastPrompt());
        self::assertStringContainsString('**Series 2: series_2**', $model->lastPrompt());
    }

    public function testItPassesTheRootContextIntoTheEvolutionPrompt(): void
    {
        $model = new ScriptedVisionModel('stable');
        $this->client($model)->analyzeEvolution(
            [Builders::summary('series_1'), Builders::summary('series_2')],
            'patient-level notes',
        );

        self::assertStringContainsString(
            "\n<context source=\"user-provided context\">\npatient-level notes\n</context>\n",
            $model->lastPrompt(),
        );
    }

    public function testAFailedEvolutionBecomesAReviewableSentenceInTheCombinedReport(): void
    {
        $evolution = $this->client(new RaisingVisionModel('429 Too Many Requests'))->analyzeEvolution(
            [Builders::summary('series_1'), Builders::summary('series_2')],
            null,
        );

        self::assertSame('Evolution analysis failed: 429 Too Many Requests', $evolution->combinedReport);
        self::assertSame(ProgressionStatus::Inconclusive, $evolution->progression);
        self::assertSame(Disclaimer::TEXT, $evolution->disclaimer);
    }

    // ── image preparation ────────────────────────────────────────────────

    public function testItDownscalesAnOversizedImageIntoTheBox(): void
    {
        $big = $this->workspace->writePng('big.png', 2048, 1024);
        $prepared = (new ImagePreparer())->prepare($big);

        $size = getimagesizefromstring($prepared->data);
        self::assertIsArray($size);
        self::assertSame(ImagePreparer::MAX_IMAGE_EDGE, $size[0]);
        self::assertSame(512, $size[1]);
        self::assertSame('image/png', $prepared->mimeType);
    }

    public function testItNeverEnlargesASmallImage(): void
    {
        $prepared = (new ImagePreparer())->prepare($this->workspace->writePng('small.png', 32, 16));

        $size = getimagesizefromstring($prepared->data);
        self::assertIsArray($size);
        self::assertSame(32, $size[0]);
        self::assertSame(16, $size[1]);
    }

    public function testItReEncodesAsPngWhateverWentIn(): void
    {
        $prepared = (new ImagePreparer())->prepare($this->imagePath);

        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $prepared->data);
    }

    public function testItRejectsAFileThatIsNotAnImage(): void
    {
        $this->expectExceptionMessage('Unsupported or corrupt image');

        (new ImagePreparer())->prepare($this->workspace->writeText('notes.png', 'this is not a png'));
    }

    // ── the clock ────────────────────────────────────────────────────────

    public function testTimestampsHaveTheJavaScriptToIsoStringShape(): void
    {
        $now = (new IsoTimestamp(new FrozenClock()))->now();

        self::assertSame('2026-02-25T00:00:00.000Z', $now);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $now);
    }

    public function testTimestampsAreNormalisedToUtc(): void
    {
        $now = (new IsoTimestamp(new FrozenClock('2026-02-25T03:00:00.000+03:00')))->now();

        self::assertSame('2026-02-25T00:00:00.000Z', $now);
    }

    public function testTheOfflineClientProducesACompleteAnalysisWithoutAModel(): void
    {
        $analysis = $this->client(new OfflineVisionModel())->analyzeImage($this->ref());

        self::assertTrue($analysis->isSuccess());
        self::assertNull($analysis->modality);
        self::assertSame(OfflineVisionModel::IMAGE_RESPONSE, $analysis->rawResponse);
    }
}
