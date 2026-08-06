<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\GeminiAnalysisClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\PromptLibrary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\SafeVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\RaisingVisionModel;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\ScriptedVisionModel;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * The repository-wide offline-fallback invariant, in its third arm.
 *
 * Arm 1 (no key → offline) and arm 2 (key → real call) are covered by
 * {@see GeminiVisionModelTest}. This file is arm 3: a key *is* set, the call
 * blows up, and the caller gets the same deterministic text as arm 1 — never a
 * crash, and never the provider's error string in something a clinician reads.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter") — the anonymous transport
 * below throws before it can read either argument; the signature is the point.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — the invariant spans the
 * whole seam, from transport to use case.
 */
final class OfflineFallbackTest extends TestCase
{
    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-fallback-');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function degraded(): SafeVisionModel
    {
        return new SafeVisionModel(new RaisingVisionModel('503 upstream exploded'));
    }

    public function testAnImageCallDegradesToTheCannedAnalysis(): void
    {
        self::assertSame(
            OfflineVisionModel::IMAGE_RESPONSE,
            $this->degraded()->generate(
                PromptLibrary::IMAGE_ANALYSIS_PROMPT,
                new \AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart('bytes'),
            ),
        );
    }

    public function testASeriesCallDegradesToTheCannedSynthesis(): void
    {
        self::assertSame(
            OfflineVisionModel::SERIES_RESPONSE,
            $this->degraded()->generate(PromptLibrary::seriesPrompt('s', 1, 'a')),
        );
    }

    public function testAnEvolutionCallDegradesToTheCannedEvolution(): void
    {
        self::assertSame(
            OfflineVisionModel::EVOLUTION_RESPONSE,
            $this->degraded()->generate(PromptLibrary::evolutionPrompt(2, 'summaries')),
        );
    }

    public function testAWorkingPrimaryIsPassedStraightThrough(): void
    {
        $primary = new ScriptedVisionModel('the real analysis', live: true);

        self::assertSame('the real analysis', (new SafeVisionModel($primary))->generate('a prompt'));
        self::assertSame(1, $primary->callCount());
    }

    public function testTheProviderErrorTextNeverReachesTheOutput(): void
    {
        $text = $this->degraded()->generate(PromptLibrary::seriesPrompt('s', 1, 'a'));

        self::assertStringNotContainsString('503', $text);
        self::assertStringNotContainsString('exploded', $text);
    }

    public function testItDegradesOnATypeErrorNotJustOnAProviderException(): void
    {
        // A real finding from this repository: an SDK can throw `TypeError` when
        // a 200 response is not the shape it expected. Narrowing the catch here
        // would reopen the crash.
        $exploding = new class () implements VisionModel {
            public function isLive(): bool
            {
                return true;
            }

            public function generate(
                string $prompt,
                ?\AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart $image = null,
            ): string {
                throw new TypeError('Return value must be of type string, Generator returned');
            }
        };

        self::assertSame(
            OfflineVisionModel::SERIES_RESPONSE,
            (new SafeVisionModel($exploding))->generate(PromptLibrary::seriesPrompt('s', 1, 'a')),
        );
    }

    public function testADegradedRunStillReportsItselfAsLive(): void
    {
        // "Live but degraded" is not the same state as "never had a key", and
        // the CLI's offline notice keys off exactly this.
        self::assertTrue($this->degraded()->isLive());
    }

    public function testTheWholeAnalysisPathDegradesToTheOfflineOne(): void
    {
        $imagePath = $this->workspace->writePng('series_1/a.png');
        $clock = new IsoTimestamp(new FrozenClock());

        $offline = new GeminiAnalysisClient(new OfflineVisionModel(), $clock);
        $degraded = new GeminiAnalysisClient($this->degraded(), $clock);
        $ref = new ImageRef($imagePath, 'series_1');

        self::assertEquals($offline->analyzeImage($ref), $degraded->analyzeImage($ref));
        self::assertEquals(
            $offline->synthesizeSeries('series_1', [Builders::analysis($imagePath, 'series_1')], null),
            $degraded->synthesizeSeries('series_1', [Builders::analysis($imagePath, 'series_1')], null),
        );
        self::assertEquals(
            $offline->analyzeEvolution([Builders::summary('a'), Builders::summary('b')], null),
            $degraded->analyzeEvolution([Builders::summary('a'), Builders::summary('b')], null),
        );
    }

    public function testTheFallbackIsConsultedOncePerFailedCall(): void
    {
        $primary = new RaisingVisionModel();
        $model = new SafeVisionModel($primary);

        $model->generate('one');
        $model->generate('two');

        self::assertSame(2, $primary->callCount);
    }
}
