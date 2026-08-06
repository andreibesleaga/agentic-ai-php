<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\E2E;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalysisPipeline;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalyzeOptions;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Console;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ExitCode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\RunAnalyze;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePreparer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\BufferedOutput;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/**
 * The committed fixture tree, run end to end.
 *
 * Everywhere else the suite generates its PNGs at run time. Here it uses the
 * bytes that are actually in the repository, so a machine or a CI runner with a
 * different GD build cannot quietly change what the pipeline is reading.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — an end-to-end test
 * legitimately names every layer it drives.
 */
final class FixtureTreeTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../fixtures';

    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-fixtures-');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    /** @return list<string> the relative paths written */
    private function analyze(): array
    {
        $runner = new RunAnalyze(
            new Console(new BufferedOutput(), new BufferedOutput()),
            new AnalysisPipeline(new IsoTimestamp(new FrozenClock())),
        );

        self::assertSame(ExitCode::Ok, $runner->run(
            self::FIXTURES,
            $this->workspace->path('output'),
            new AnalyzeOptions(),
            new OfflineVisionModel(),
        ));

        return $this->workspace->files('output');
    }

    public function testTheCommittedFixturesAreRealPngs(): void
    {
        foreach (['series_1/test_image_1.png', 'series_2/test_image_2.png'] as $relative) {
            $bytes = (string) file_get_contents(self::FIXTURES . '/' . $relative);

            self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $bytes, $relative);
            self::assertLessThan(2048, strlen($bytes), $relative . ' is not tiny any more');
        }
    }

    public function testTheFixtureTreeProducesTheFullSetOfReports(): void
    {
        self::assertSame([
            'combined_diagnostic_report.md',
            'evolution_analysis.json',
            'series_1/series_summary.md',
            'series_1/test_image_1_analysis.json',
            'series_1/test_image_2_analysis.json',
            'series_1/test_image_3_analysis.json',
            'series_2/series_summary.md',
            'series_2/test_image_1_analysis.json',
            'series_2/test_image_2_analysis.json',
        ], $this->analyze());
    }

    public function testEveryReportFromTheFixtureTreeCarriesTheDisclaimer(): void
    {
        foreach ($this->analyze() as $relative) {
            self::assertStringContainsString(
                Disclaimer::TEXT,
                (string) file_get_contents($this->workspace->path('output', ...explode('/', $relative))),
                $relative,
            );
        }
    }

    public function testTheFixtureImagesSurviveThePreparationStepUnenlarged(): void
    {
        $prepared = (new ImagePreparer())->prepare(self::FIXTURES . '/series_2/test_image_1.png');
        $size = getimagesizefromstring($prepared->data);

        self::assertIsArray($size);
        self::assertSame(48, $size[0]);
        self::assertSame(24, $size[1]);
    }
}
