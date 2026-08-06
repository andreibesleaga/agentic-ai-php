<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ResponseParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The lightweight extractors, including every "found nothing" path — those
 * matter more than the happy ones, because a parser that invents a value is how
 * a summary turns into a claim.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — five extractors, each with
 * a "found nothing" case that matters more than the happy one.
 */
final class ResponseParserTest extends TestCase
{
    private const string FULL_RESPONSE = <<<'TEXT'
        ### 1. Image Type & Region
        Modality: MRI of the lumbar spine.

        ### 2. Key Findings
        - Disc desiccation at L4-L5
        -
        - Mild facet arthropathy
        not a bullet

        ### 3. Diagnostic Assessment
        Primary: Degenerative disc disease
        ### 4. Patient-Friendly Explanation
        The cushions between your spine bones have dried out a little.

        ### 5. Research Context
        No sources.
        TEXT;

    private function parser(): ResponseParser
    {
        return new ResponseParser();
    }

    #[DataProvider('modalities')]
    public function testItExtractsEveryRecognisedModality(string $text, string $expected): void
    {
        self::assertSame($expected, $this->parser()->modality($text));
    }

    /** @return iterable<string, array{string, string}> */
    public static function modalities(): iterable
    {
        yield 'x-ray' => ['Modality: X-ray of the chest', 'X-ray'];
        yield 'mri' => ['modality MRI', 'MRI'];
        yield 'ct' => ['Modality: CT with contrast', 'CT'];
        yield 'ultrasound' => ['Modality:  Ultrasound', 'Ultrasound'];
        yield 'pet' => ['Modality: PET', 'PET'];
        yield 'nuclear' => ['Modality: Nuclear Medicine', 'Nuclear Medicine'];
    }

    public function testItReturnsNoModalityWhenTheResponseNamesNone(): void
    {
        self::assertNull($this->parser()->modality('There is no such heading here.'));
    }

    public function testItPullsTheBulletsOutOfTheKeyFindingsSection(): void
    {
        self::assertSame(
            ['Disc desiccation at L4-L5', 'Mild facet arthropathy'],
            $this->parser()->findings(self::FULL_RESPONSE),
        );
    }

    public function testItReturnsNoFindingsWhenTheSectionIsAbsent(): void
    {
        self::assertSame([], $this->parser()->findings('Nothing structured in here.'));
    }

    public function testItPullsThePatientFriendlyParagraph(): void
    {
        self::assertSame(
            'The cushions between your spine bones have dried out a little.',
            $this->parser()->summary(self::FULL_RESPONSE),
        );
    }

    public function testItReturnsNoSummaryWhenTheSectionIsAbsent(): void
    {
        self::assertNull($this->parser()->summary('### 2. Key Findings\n- one'));
    }

    public function testItPullsThePrimaryDiagnosisLine(): void
    {
        self::assertSame('Degenerative disc disease', $this->parser()->diagnosis(self::FULL_RESPONSE));
    }

    public function testItFallsBackToSeeFullReportWhenNoPrimaryLineExists(): void
    {
        self::assertSame(ResponseParser::DIAGNOSIS_FALLBACK, $this->parser()->diagnosis('no diagnosis here'));
        self::assertSame('See full report', ResponseParser::DIAGNOSIS_FALLBACK);
    }

    #[DataProvider('progressions')]
    public function testItMapsReportTextOntoAProgression(string $text, ProgressionStatus $expected): void
    {
        self::assertSame($expected, $this->parser()->progression($text));
    }

    /** @return iterable<string, array{string, ProgressionStatus}> */
    public static function progressions(): iterable
    {
        yield 'improving' => ['Overall the findings are improving.', ProgressionStatus::Improving];
        yield 'worsening' => ['The effusion is worsening.', ProgressionStatus::Worsening];
        yield 'stable' => ['Appearances are stable.', ProgressionStatus::Stable];
        yield 'nothing recognised' => ['No comparison possible.', ProgressionStatus::Inconclusive];
        yield 'case insensitive' => ['IMPROVING', ProgressionStatus::Improving];
        yield 'improving wins over stable' => ['stable but improving', ProgressionStatus::Improving];
    }

    public function testParsingProducesEveryFieldAtOnce(): void
    {
        $extracted = $this->parser()->parse(self::FULL_RESPONSE);

        self::assertSame(self::FULL_RESPONSE, $extracted->rawResponse);
        self::assertSame('MRI', $extracted->modality);
        self::assertCount(2, $extracted->findings);
        self::assertNotNull($extracted->summary);
    }

    public function testParsingUnstructuredProseYieldsNothingButTheRawText(): void
    {
        $extracted = $this->parser()->parse('The model replied with an apology.');

        self::assertSame('The model replied with an apology.', $extracted->rawResponse);
        self::assertNull($extracted->modality);
        self::assertSame([], $extracted->findings);
        self::assertNull($extracted->summary);
    }
}
