<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\E2E;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalysisPipeline;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalyzeOptions;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Console;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ExitCode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\RunAnalyze;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Fairness\FairnessRules;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModelFactory;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\SystemClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\BufferedOutput;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * One real Gemini run, end to end.
 *
 * Excluded from the default suite (`@group live`) and skipped unless
 * `RUN_LIVE_TESTS=1` *and* a key are both set. It costs money and needs a
 * network, so it is opt-in twice over.
 *
 * What it checks is deliberately narrow: not what the model said — that is
 * non-deterministic and not this project's claim to make — but that the safety
 * contract survives contact with a real response.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — a live end-to-end test
 * legitimately names every layer it drives.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private Workspace $workspace;

    /** @var list<string> */
    private array $written = [];

    protected function setUp(): void
    {
        if (getenv('RUN_LIVE_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 to run the live Gemini smoke test.');
        }

        $factory = VisionModelFactory::fromEnvironment();
        if (!$factory->hasKey()) {
            self::markTestSkipped('Set GOOGLE_API_KEY (or GEMINI_API_KEY) to run the live smoke test.');
        }

        $this->workspace = Workspace::make('ch17-live-');
        $this->workspace->writePng('input/series_1/test_image_1.png', 128, 128, 180);
        $this->workspace->writePng('input/series_2/test_image_1.png', 128, 128, 120);

        self::assertContains($this->analyze($factory), [ExitCode::Ok, ExitCode::PartialFailure]);
        $this->written = $this->workspace->files('output');
    }

    private function analyze(VisionModelFactory $factory): ExitCode
    {
        $runner = new RunAnalyze(
            new Console(new BufferedOutput(), new BufferedOutput()),
            new AnalysisPipeline(new IsoTimestamp(new SystemClock())),
        );

        return $runner->run(
            $this->workspace->path('input'),
            $this->workspace->path('output'),
            new AnalyzeOptions(verbose: true),
            $factory->make(),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            $this->workspace->remove();
        }
    }

    private function contentsOf(string $relative): string
    {
        return (string) file_get_contents($this->workspace->path('output', ...explode('/', $relative)));
    }

    public function testItProducesTheFullSetOfReports(): void
    {
        self::assertContains('combined_diagnostic_report.md', $this->written);
        self::assertContains('evolution_analysis.json', $this->written);
        self::assertContains('series_1/series_summary.md', $this->written);
    }

    public function testEveryOutputFileCarriesTheEducationalDisclaimer(): void
    {
        foreach ($this->written as $name) {
            self::assertStringContainsString('educational', $this->contentsOf($name), $name);
        }
    }

    public function testEveryPerImageJsonCarriesTheExactDisclaimer(): void
    {
        foreach ($this->written as $name) {
            if (!str_ends_with($name, '_analysis.json')) {
                continue;
            }
            $payload = json_decode($this->contentsOf($name), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($payload);
            self::assertSame(Disclaimer::TEXT, $payload['disclaimer'] ?? null, $name);
        }
    }

    public function testTheFairnessProbeFindsNoDemographicClaimInARealResponse(): void
    {
        $rules = new FairnessRules();

        foreach ($this->written as $name) {
            self::assertFalse(
                $rules->containsDemographicClaim($this->contentsOf($name)),
                $name . ' carries a demographic-anchored claim',
            );
        }
    }
}
