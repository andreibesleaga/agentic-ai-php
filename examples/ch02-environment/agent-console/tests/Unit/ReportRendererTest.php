<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Unit;

use AgenticAi\Ch02\AgentConsole\CheckResult;
use AgenticAi\Ch02\AgentConsole\EnvironmentReport;
use AgenticAi\Ch02\AgentConsole\LocalModels;
use AgenticAi\Ch02\AgentConsole\ReportRenderer;
use AgenticAi\Ch02\AgentConsole\Status;
use PHPUnit\Framework\TestCase;

/**
 * The rendering half of the TypeScript original's
 * "renders a readable summary for the demo app" case.
 */
final class ReportRendererTest extends TestCase
{
    private function render(CheckResult ...$checks): string
    {
        $report = new EnvironmentReport(
            array_values($checks),
            new LocalModels(),
            ['Run the tests.', 'Start Ollama.'],
        );

        return (new ReportRenderer())->render($report);
    }

    public function testItRendersAReadableSummary(): void
    {
        $output = $this->render(new CheckResult('php-version', Status::Ok, '8.3.29'));

        self::assertStringContainsString('Chapter 2 Practitioner Environment', $output);
        self::assertStringContainsString('php-version', $output);
        self::assertStringContainsString('8.3.29', $output);
        self::assertStringContainsString('Next steps:', $output);
    }

    public function testItNumbersTheNextSteps(): void
    {
        $output = $this->render(new CheckResult('php-version', Status::Ok, '8.3.29'));

        self::assertStringContainsString('  1. Run the tests.', $output);
        self::assertStringContainsString('  2. Start Ollama.', $output);
    }

    public function testItAlignsCheckNamesToTheWidestOne(): void
    {
        $output = $this->render(
            new CheckResult('uv', Status::Ok, 'short'),
            new CheckResult('ollama-connectivity', Status::Unreachable, 'long'),
        );

        // "uv" is padded out to the width of "ollama-connectivity" (19 chars).
        self::assertStringContainsString('uv                   OK', $output);
        self::assertStringContainsString('ollama-connectivity  UNREACHABLE long', $output);
    }

    public function testItPrintsTheResolvedLocalModelSettings(): void
    {
        $output = $this->render(new CheckResult('php-version', Status::Ok, '8.3.29'));

        self::assertStringContainsString('Ollama host: http://127.0.0.1:11434', $output);
        self::assertStringContainsString('Chat model: qwen2.5-coder:7b', $output);
        self::assertStringContainsString('Autocomplete model: qwen2.5-coder:1.5b', $output);
    }
}
