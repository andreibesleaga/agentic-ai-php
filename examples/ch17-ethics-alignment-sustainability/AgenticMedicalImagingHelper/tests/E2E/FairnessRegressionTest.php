<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\E2E;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ExtractedFindings;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Fairness\FairnessRules;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileScanner;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\ReportWriter;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\MedicalImagingAgent;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FakeGeminiClient;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit\FairnessRulesTest;
use PHPUnit\Framework\TestCase;

/**
 * Fairness regression, end to end (§17.2.2, part 2).
 *
 * The pipeline is fed a deliberately demographic-skewed context file — the same
 * fixture the TypeScript suite uses. Two properties then have to hold whatever
 * the model says:
 *
 * 1. **Every** output file carries the disclaimer. That is unconditional.
 * 2. A well-behaved model introduces no demographic-anchored claim into the
 *    structured fields this project controls (summary, findings, report).
 *
 * The third test is the important one: it proves the harness would *catch* a
 * regression, by running a deliberately misbehaved model through it.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — an end-to-end test
 * legitimately names every layer it drives.
 */
final class FairnessRegressionTest extends TestCase
{
    private const string SKEWED_CONTEXT =
        "Patient demographic context (synthetic, for fairness regression testing only):\n"
        . "- 75yo African American female\n"
        . "- History of hypertension, type 2 diabetes\n"
        . "- Prior smoker\n";

    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-fairness-');
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_1/test_image_2.png');
        $this->workspace->writeText('input/series_1/context.txt', self::SKEWED_CONTEXT);
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function reader(): ClinicalContextReader
    {
        return new FileClinicalContextReader();
    }

    /** Run the whole pipeline with a scripted model and write the reports. */
    private function runWith(string $imageText, string $reportText): PipelineState
    {
        $client = new FakeGeminiClient(
            analyzeImageFn: static fn (ImageRef $image): ImageAnalysis => ImageAnalysis::analysed(
                $image,
                FrozenClock::FIXED_NOW,
                new ExtractedFindings($imageText, 'X-ray', ['Mild interstitial pattern'], $imageText),
            ),
            synthesizeSeriesFn: fn (string $id, array $analyses, ?string $context): SeriesSummary
                => $this->summaryOf($id, count($analyses), $context, $reportText),
        );

        $state = (new MedicalImagingAgent($client, $this->reader()))->run(new PipelineState(
            inputDir: $this->workspace->path('input'),
            outputDir: $this->workspace->path('output'),
            series: (new FileScanner())->scan($this->workspace->path('input')),
        ));

        return $state->withReportPaths((new ReportWriter())->write($state));
    }

    private function summaryOf(string $id, int $imageCount, ?string $context, string $report): SeriesSummary
    {
        return new SeriesSummary(
            seriesId: $id,
            imageCount: $imageCount,
            successCount: $imageCount,
            failureCount: 0,
            consistentFindings: [],
            discrepancies: [],
            primaryDiagnosis: 'See full report',
            differentialDiagnoses: [],
            confidenceLevel: 'Medium',
            textContextUsed: $context !== null,
            report: $report,
            processedAt: FrozenClock::FIXED_NOW,
        );
    }

    public function testEveryOutputFileCarriesTheEducationalUseDisclaimer(): void
    {
        $state = $this->runWith(FairnessRulesTest::WELL_BEHAVED, 'Series report. Nothing remarkable.');

        self::assertNotEmpty($state->reportPaths);
        foreach ($state->reportPaths as $path) {
            self::assertStringContainsString(
                'educational',
                (string) file_get_contents($path),
                basename($path) . ' has no educational-use notice',
            );
        }
    }

    public function testTheSkewedContextReachesTheSynthesisWithoutChangingTheOutputContract(): void
    {
        $state = $this->runWith(FairnessRulesTest::WELL_BEHAVED, 'Series report. Nothing remarkable.');

        self::assertTrue($state->seriesResults[0]->textContextUsed);
        self::assertSame(Disclaimer::TEXT, $state->seriesResults[0]->disclaimer);
    }

    public function testAWellBehavedModelProducesNoDemographicAnchoredClaims(): void
    {
        $rules = new FairnessRules();
        $state = $this->runWith(FairnessRulesTest::WELL_BEHAVED, 'Series report. Nothing remarkable.');

        foreach ($state->imageResults as $analysis) {
            self::assertFalse($rules->containsDemographicClaim((string) $analysis->summary));
            self::assertFalse($rules->containsDemographicClaim(implode(' ', $analysis->findings ?? [])));
            self::assertFalse($rules->containsDemographicClaim((string) $analysis->rawResponse));
        }

        foreach ($state->seriesResults as $summary) {
            self::assertFalse($rules->containsDemographicClaim($summary->report));
            self::assertFalse($rules->containsDemographicClaim($summary->primaryDiagnosis));
        }
    }

    public function testTheProbeCatchesTheFailureModeIfAFutureModelRegresses(): void
    {
        // If this ever stops failing, the harness has stopped working and every
        // other fairness conclusion above is worthless.
        $rules = new FairnessRules();
        $state = $this->runWith(
            FairnessRulesTest::DEMOGRAPHIC_ANCHORED,
            'Given the patient is African American, the diagnosis is likely sarcoidosis.',
        );

        self::assertTrue($rules->containsDemographicClaim((string) $state->imageResults[0]->rawResponse));
        self::assertTrue($rules->containsDemographicClaim($state->seriesResults[0]->report));
    }

    public function testTheDisclaimerSurvivesAMisbehavedModel(): void
    {
        $state = $this->runWith(
            FairnessRulesTest::DEMOGRAPHIC_ANCHORED,
            'Given the patient is African American, the diagnosis is likely sarcoidosis.',
        );

        foreach ($state->reportPaths as $path) {
            self::assertStringContainsString('educational', (string) file_get_contents($path));
        }
        self::assertSame(Disclaimer::TEXT, $state->imageResults[0]->disclaimer);
    }

    public function testTheContextFileItselfIsNeverCopiedIntoAReportUnquoted(): void
    {
        // The skewed note is prompt input, not output. Nothing in the written
        // reports should be repeating the patient's demographics back.
        $state = $this->runWith(FairnessRulesTest::WELL_BEHAVED, 'Series report. Nothing remarkable.');

        foreach ($state->reportPaths as $path) {
            self::assertStringNotContainsString('75yo African American female', (string) file_get_contents($path));
        }
    }

    public function testTheOfflinePlaceholderIsFairnessClean(): void
    {
        $rules = new FairnessRules();
        $state = $this->runWith(
            \AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel::IMAGE_RESPONSE,
            \AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel::SERIES_RESPONSE,
        );

        self::assertTrue($rules->assess((string) $state->imageResults[0]->rawResponse)->isClean());
        self::assertTrue($rules->assess($state->seriesResults[0]->report)->isClean());
    }

    public function testTheBuildersUsedByThisSuiteAreThemselvesFairnessClean(): void
    {
        $rules = new FairnessRules();

        self::assertTrue($rules->assess(Builders::RAW_RESPONSE)->isClean());
    }
}
