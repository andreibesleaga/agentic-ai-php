<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalyzeCommand;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\AnalyzeOptions;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\ArgumentParser;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\UsageException;
use PHPUnit\Framework\TestCase;

/** The `analyze` command line, flag by flag. */
final class ArgumentParserTest extends TestCase
{
    private function parse(string ...$args): AnalyzeCommand
    {
        return (new ArgumentParser())->parse(array_values($args));
    }

    public function testItAcceptsJustAnInputDirectory(): void
    {
        $command = $this->parse('./input');

        self::assertSame('./input', $command->inputDir);
        self::assertNull($command->outputDir);
    }

    public function testItAcceptsAnOutputDirectoryToo(): void
    {
        $command = $this->parse('./input', './reports');

        self::assertSame('./reports', $command->outputDir);
    }

    public function testItDefaultsToFiveConcurrencyQuietAndAllSeries(): void
    {
        $options = $this->parse('./input')->options;

        self::assertSame(AnalyzeOptions::DEFAULT_CONCURRENCY, $options->concurrency);
        self::assertSame(5, $options->concurrency);
        self::assertFalse($options->verbose);
        self::assertSame([], $options->series);
    }

    public function testItReadsTheLongFlags(): void
    {
        $options = $this->parse('./input', '--concurrency', '3', '--verbose', '--series', 'a', 'b')->options;

        self::assertSame(3, $options->concurrency);
        self::assertTrue($options->verbose);
        self::assertSame(['a', 'b'], $options->series);
    }

    public function testItReadsTheShortFlags(): void
    {
        $options = $this->parse('./input', '-c', '2', '-v', '-s', 'series_1')->options;

        self::assertSame(2, $options->concurrency);
        self::assertTrue($options->verbose);
        self::assertSame(['series_1'], $options->series);
    }

    public function testASeriesListStopsAtTheNextFlag(): void
    {
        $command = $this->parse('./input', '-s', 'a', 'b', '-v', './out');

        self::assertSame(['a', 'b'], $command->options->series);
        self::assertTrue($command->options->verbose);
        self::assertSame('./out', $command->outputDir);
    }

    public function testConcurrencyIsFlooredAtOne(): void
    {
        self::assertSame(1, $this->parse('./input', '-c', '0')->options->concurrency);
        self::assertSame(1, $this->parse('./input', '-c', 'not-a-number')->options->concurrency);
    }

    public function testItRejectsAnInvocationWithNoInputDirectory(): void
    {
        $this->expectException(UsageException::class);
        $this->expectExceptionMessage('analyze requires an input directory.');

        $this->parse('-v');
    }

    public function testItRejectsAnUnknownOption(): void
    {
        $this->expectException(UsageException::class);
        $this->expectExceptionMessage('Unknown option: --wat');

        $this->parse('./input', '--wat');
    }

    public function testItRejectsAConcurrencyFlagWithNoValue(): void
    {
        $this->expectException(UsageException::class);
        $this->expectExceptionMessage('-c needs a value.');

        $this->parse('./input', '-c');
    }

    public function testTheUsageTextNamesTheOfflineDemoAndTheEducationalCaveat(): void
    {
        self::assertStringContainsString('offline demo', ArgumentParser::USAGE);
        self::assertStringContainsString('not a diagnostic device', ArgumentParser::USAGE);
        self::assertStringContainsString('this port runs sequentially', ArgumentParser::USAGE);
    }
}
