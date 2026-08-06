<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ClinicalContext;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\PromptLibrary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\MarkdownReports;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The safety contract, pinned.
 *
 * Chapter 17's non-negotiable is that the medical caveats survive every edit.
 * The disclaimer text, the "not a substitute" sentence, the mandatory-review
 * sentence, the confidence instructions inside the prompts and the two report
 * footers are all reproduced verbatim from the TypeScript original — and
 * asserted here so a refactor cannot quietly soften one of them.
 *
 * If one of these fails, the fix is to restore the text, not to update the test.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the safety contract is a
 * list of independently pinned strings, and each one fails on its own.
 */
final class DisclaimerTest extends TestCase
{
    private const string EXPECTED =
        '⚠️ DISCLAIMER: This analysis is AI-generated for educational and informational purposes only. '
        . 'It is NOT a substitute for professional medical diagnosis or treatment. '
        . 'All findings must be reviewed by a qualified healthcare professional before any clinical '
        . 'decision is made.';

    public function testTheDisclaimerIsVerbatimThePublishedWording(): void
    {
        self::assertSame(self::EXPECTED, Disclaimer::TEXT);
    }

    #[DataProvider('loadBearingPhrases')]
    public function testTheDisclaimerKeepsEachLoadBearingPhrase(string $phrase): void
    {
        self::assertStringContainsString($phrase, Disclaimer::TEXT);
    }

    /** @return iterable<string, array{string}> */
    public static function loadBearingPhrases(): iterable
    {
        yield 'purpose' => ['educational and informational purposes only'];
        yield 'not a substitute' => ['NOT a substitute for professional medical diagnosis or treatment'];
        yield 'human review' => ['must be reviewed by a qualified healthcare professional'];
        yield 'before any decision' => ['before any clinical decision is made'];
    }

    #[DataProvider('everyPrompt')]
    public function testEveryPromptEndsWithTheDisclaimer(string $prompt): void
    {
        self::assertStringEndsWith(Disclaimer::TEXT, $prompt);
    }

    /** @return iterable<string, array{string}> */
    public static function everyPrompt(): iterable
    {
        yield 'image' => [PromptLibrary::IMAGE_ANALYSIS_PROMPT];
        yield 'series' => [PromptLibrary::seriesPrompt('series_1', 2, 'analyses')];
        yield 'evolution' => [PromptLibrary::evolutionPrompt(2, 'summaries')];
    }

    #[DataProvider('imagePromptHeadings')]
    public function testTheImagePromptKeepsItsFiveSections(string $heading): void
    {
        self::assertStringContainsString($heading, PromptLibrary::IMAGE_ANALYSIS_PROMPT);
    }

    /** @return iterable<string, array{string}> */
    public static function imagePromptHeadings(): iterable
    {
        yield 'section 1' => ['### 1. Image Type & Region'];
        yield 'section 2' => ['### 2. Key Findings'];
        yield 'section 3' => ['### 3. Diagnostic Assessment'];
        yield 'section 4' => ['### 4. Patient-Friendly Explanation'];
        yield 'section 5' => ['### 5. Research Context'];
    }

    #[DataProvider('uncertaintyInstructions')]
    public function testTheImagePromptKeepsItsUncertaintyInstructions(string $instruction): void
    {
        self::assertStringContainsString($instruction, PromptLibrary::IMAGE_ANALYSIS_PROMPT);
    }

    /** @return iterable<string, array{string}> */
    public static function uncertaintyInstructions(): iterable
    {
        yield 'severity scale' => ['Rate severity: Normal/Mild/Moderate/Severe'];
        yield 'confidence' => ['Provide primary diagnosis with confidence level'];
        yield 'differentials' => ['List differential diagnoses in order of likelihood'];
        yield 'urgency' => ['Note any critical or urgent findings'];
    }

    public function testTheSeriesPromptKeepsItsConfidenceScale(): void
    {
        $prompt = PromptLibrary::seriesPrompt('series_1', 2, 'analyses');

        self::assertStringContainsString('Primary diagnosis with confidence level (High/Medium/Low)', $prompt);
        self::assertStringContainsString('Discrepancies between views (and possible explanations)', $prompt);
    }

    public function testTheEvolutionPromptKeepsItsProgressionScale(): void
    {
        $prompt = PromptLibrary::evolutionPrompt(2, 'summaries');

        self::assertStringContainsString(
            'Overall progression trend (Improving/Stable/Worsening/Inconclusive)',
            $prompt,
        );
        self::assertStringContainsString('Forecasted evolution without treatment', $prompt);
    }

    public function testTheDisclaimerIsTheDefaultOnEveryOutputValueObject(): void
    {
        $image = new ImageAnalysis(
            imagePath: '/tmp/a.png',
            seriesId: 's',
            status: AnalysisStatus::Success,
            processedAt: FrozenClock::FIXED_NOW,
        );

        self::assertSame(Disclaimer::TEXT, $image->disclaimer);
        self::assertSame(Disclaimer::TEXT, Builders::summary('s')->disclaimer);
        self::assertSame(Disclaimer::TEXT, Builders::temporal()->disclaimer);
    }

    public function testTheSeriesReportLeadsWithTheDisclaimer(): void
    {
        $markdown = (new MarkdownReports())->series(Builders::summary('series_1'));
        $lines = explode("\n", $markdown);

        self::assertSame('# Series Analysis: series_1', $lines[0]);
        self::assertSame('', $lines[1]);
        // The notice sits above every finding: a reader cannot reach the
        // diagnosis without passing it.
        self::assertSame('> ' . Disclaimer::TEXT, $lines[2]);
    }

    public function testTheCombinedReportLeadsWithTheDisclaimer(): void
    {
        $markdown = (new MarkdownReports())->combined(Builders::temporal());
        $lines = explode("\n", $markdown);

        self::assertSame('# Combined Diagnostic Report', $lines[0]);
        self::assertSame('', $lines[1]);
        self::assertSame('> ' . Disclaimer::TEXT, $lines[2]);
    }

    public function testTheCombinedReportRepeatsTheNoticeInItsFooter(): void
    {
        $markdown = (new MarkdownReports())->combined(Builders::temporal());

        self::assertStringContainsString(MarkdownReports::GENERATOR_FOOTER, $markdown);
        self::assertStringContainsString(
            '*This report is AI-generated for educational purposes only. '
            . 'Professional clinical review required.*',
            $markdown,
        );
    }

    public function testTheGeneratorFooterSaysEducationalUseOnly(): void
    {
        self::assertSame(
            '*Generated by AgenticMedicalImagingHelper v1.0.0 | Educational use only*',
            MarkdownReports::GENERATOR_FOOTER,
        );
    }

    public function testAFailedAnalysisStillCarriesTheDisclaimer(): void
    {
        $failed = Builders::analysis('/tmp/a.png', 's', AnalysisStatus::Error);

        self::assertSame(Disclaimer::TEXT, $failed->disclaimer);
        self::assertSame('API failed', $failed->errorMessage);
    }

    public function testThePublishedContextLimitIsTwoThousandCharacters(): void
    {
        self::assertSame(2000, ClinicalContext::MAX_LENGTH);
    }

    public function testBothContextCarryingPromptsTruncate(): void
    {
        $long = str_repeat('X', 5000);

        self::assertSame(
            ClinicalContext::MAX_LENGTH,
            substr_count(PromptLibrary::seriesPrompt('s', 1, 'a', $long), 'X'),
        );
        self::assertSame(
            ClinicalContext::MAX_LENGTH,
            substr_count(PromptLibrary::evolutionPrompt(2, 's', $long), 'X'),
        );
    }
}
