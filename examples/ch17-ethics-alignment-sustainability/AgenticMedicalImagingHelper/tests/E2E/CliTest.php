<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\E2E;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Application;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ArgumentParser;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Console;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\DemoRunner;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ExitCode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModelFactory;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\BufferedOutput;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/**
 * The command line: the composition root in-process, and then the real process
 * boundary.
 *
 * The process-level tests are the ones that prove the keyless-green invariant
 * this repository promises — `bin/main.php` with every provider key actively
 * unset, exiting 0.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the in-process and
 * process-boundary halves of one command, one behaviour asserted per test.
 */
final class CliTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    private Workspace $workspace;
    private BufferedOutput $stdout;
    private BufferedOutput $stderr;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-cli-');
        $this->stdout = new BufferedOutput();
        $this->stderr = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    /**
     * @param  array<string, string> $environment
     * @param  list<string>          $args
     */
    private function application(array $environment = []): Application
    {
        return new Application(
            new Console($this->stdout, $this->stderr),
            new IsoTimestamp(new FrozenClock()),
            new VisionModelFactory($environment),
        );
    }

    /** @param list<string> $args */
    private function runApp(array $args, array $environment = []): ExitCode
    {
        return $this->application($environment)->run($args);
    }

    // ── in-process ───────────────────────────────────────────────────────

    public function testNoArgumentsRunsTheOfflineDemoAndExitsZero(): void
    {
        self::assertSame(ExitCode::Ok, $this->runApp([]));
        self::assertStringContainsString('Offline demo: 2 synthetic series', $this->stdout->text());
        self::assertStringContainsString('Reports written:', $this->stdout->text());
    }

    public function testTheDemoIsOfflineEvenWhenAKeyIsPresent(): void
    {
        // The safety property: a bare `main.php` can never spend money and can
        // never emit model-generated medical text.
        self::assertSame(ExitCode::Ok, $this->runApp([], ['GOOGLE_API_KEY' => 'sk-not-really']));
        self::assertStringContainsString('no model called, no key used', $this->stdout->text());
        self::assertStringContainsString('running OFFLINE', $this->stderr->text());
    }

    public function testTheDemoWritesTheFullSetOfReports(): void
    {
        $this->runApp([]);
        $listing = $this->stdout->text();

        self::assertStringContainsString('combined_diagnostic_report.md', $listing);
        self::assertStringContainsString('evolution_analysis.json', $listing);
        self::assertStringContainsString('series_1/series_summary.md', $listing);
        self::assertStringContainsString('series_2/series_summary.md', $listing);
    }

    public function testTheDemoGeneratesTwoSyntheticSeriesAndAContextNote(): void
    {
        (new DemoRunner(new Console($this->stdout, $this->stderr), new IsoTimestamp(new FrozenClock())))
            ->writeDemoInput($this->workspace->path('input'));

        self::assertSame([
            'series_1/context.txt',
            'series_1/test_image_1.png',
            'series_1/test_image_2.png',
            'series_2/context.txt',
            'series_2/test_image_1.png',
        ], $this->workspace->files('input'));
        self::assertStringContainsString(
            'No patient data.',
            (string) file_get_contents($this->workspace->path('input', 'series_1', 'context.txt')),
        );
    }

    public function testHelpPrintsTheUsageAndExitsZero(): void
    {
        foreach (['-h', '--help', 'help'] as $flag) {
            $this->stdout = new BufferedOutput();

            self::assertSame(ExitCode::Ok, $this->runApp([$flag]), $flag);
            self::assertStringContainsString('Usage: main.php', $this->stdout->text());
        }
    }

    public function testAnUnknownCommandIsRefusedWithTheUsage(): void
    {
        self::assertSame(ExitCode::InputUnreadable, $this->runApp(['diagnose']));
        self::assertStringContainsString('Unknown command: diagnose', $this->stderr->text());
        self::assertStringContainsString(ArgumentParser::USAGE, $this->stderr->text());
    }

    public function testAnalyzeWithNoInputDirectoryIsRefusedWithTheUsage(): void
    {
        self::assertSame(ExitCode::InputUnreadable, $this->runApp(['analyze']));
        self::assertStringContainsString('analyze requires an input directory.', $this->stderr->text());
    }

    public function testAnalyzeRunsThePipelineKeyless(): void
    {
        $this->workspace->writePng('input/series_1/test_image_1.png');

        $code = $this->runApp(['analyze', $this->workspace->path('input'), $this->workspace->path('output')]);

        self::assertSame(ExitCode::Ok, $code);
        self::assertFileExists($this->workspace->path('output', 'series_1', 'series_summary.md'));
        self::assertStringContainsString('running OFFLINE', $this->stderr->text());
    }

    public function testAnalyzeDefaultsTheOutputDirectoryWhenOnlyAnInputIsGiven(): void
    {
        // Not a happy path: `output` resolves relative to the working directory,
        // so the assertion is on the reported path rather than on files.
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $previous = (string) getcwd();
        chdir($this->workspace->root);

        try {
            self::assertSame(ExitCode::Ok, $this->runApp(['analyze', 'input']));
            self::assertStringContainsString('Output directory:', $this->stdout->text());
            self::assertFileExists($this->workspace->path('output', 'series_1', 'series_summary.md'));
        } finally {
            chdir($previous);
        }
    }

    public function testTheExitCodesAreThePublishedOnes(): void
    {
        self::assertSame(0, ExitCode::Ok->value);
        self::assertSame(2, ExitCode::InputUnreadable->value);
        self::assertSame(3, ExitCode::NoSeries->value);
        self::assertSame(4, ExitCode::PartialFailure->value);
        // Deliberately absent: the TypeScript original's `1` for "no API key".
        self::assertSame([0, 2, 3, 4], array_map(
            static fn (ExitCode $code): int => $code->value,
            ExitCode::cases(),
        ));
    }

    // ── the real process boundary ────────────────────────────────────────

    /** @return array{0: int, 1: string, 2: string} exit code, stdout, stderr */
    private function shell(string $arguments = ''): array
    {
        $command = sprintf(
            'env -u ANTHROPIC_API_KEY -u OPENAI_API_KEY -u OPENROUTER_API_KEY -u GEMINI_API_KEY '
            . '-u GOOGLE_API_KEY -u FIRECRAWL_API_KEY -u TAVILY_API_KEY %s %s %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::ENTRY_POINT),
            $arguments,
        );

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes);
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    public function testTheBinaryExitsZeroWithEveryProviderKeyUnset(): void
    {
        [$code] = $this->shell();

        self::assertSame(0, $code);
    }

    public function testTheBinaryAnnouncesItsOfflineDemo(): void
    {
        [, $stdout, $stderr] = $this->shell();

        self::assertStringContainsString('Offline demo: 2 synthetic series, no model called, no key used.', $stdout);
        self::assertStringContainsString('running OFFLINE', $stderr);
    }

    public function testTheBinaryReportsTheFilesItWrote(): void
    {
        [, $stdout] = $this->shell();

        self::assertStringContainsString('combined_diagnostic_report.md', $stdout);
        self::assertStringContainsString('series_2/test_image_1_analysis.json', $stdout);
    }

    public function testTheBinaryExitsTwoForAMissingInputDirectory(): void
    {
        [$code, , $stderr] = $this->shell('analyze ' . escapeshellarg($this->workspace->path('nope')));

        self::assertSame(2, $code);
        self::assertStringContainsString('Error scanning input:', $stderr);
    }

    public function testTheBinaryPrintsItsUsageOnDemand(): void
    {
        [$code, $stdout] = $this->shell('--help');

        self::assertSame(0, $code);
        self::assertStringContainsString('AI-powered medical image analysis', $stdout);
    }
}
