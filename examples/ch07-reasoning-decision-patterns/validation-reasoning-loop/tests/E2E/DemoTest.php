<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\E2E;

use PHPUnit\Framework\TestCase;

/**
 * The process boundary: `bin/main.php` run as a real command with the provider
 * key actively unset, which is the keyless-green invariant this repository
 * promises.
 */
final class DemoTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    /** @return array{0:int,1:string} exit code and stdout */
    private function runDemo(string $goal = ''): array
    {
        $command = sprintf(
            'OPENROUTER_API_KEY= %s %s %s 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::ENTRY_POINT),
            $goal === '' ? '' : escapeshellarg($goal),
        );

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }

    public function testTheDemoExitsZeroWithNoApiKeySet(): void
    {
        [$exitCode, $stdout] = $this->runDemo();

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('proposer: scripted (no API key)', $stdout);
    }

    public function testTheLoopConvergesOnTheThirdProposalAndExecutesEveryStep(): void
    {
        [, $stdout] = $this->runDemo();

        self::assertStringContainsString('Loop iterations: 3', $stdout);
        self::assertStringContainsString('Plan accepted (3 steps):', $stdout);
        self::assertStringContainsString('1. search({"query":"topic"})', $stdout);
        self::assertStringContainsString('2. validate-evidence({"ids":["doc-A"]})', $stdout);
        self::assertStringContainsString('3. draft({"topic":"topic"})', $stdout);
    }

    public function testASuccessfulRunWritesNoReflections(): void
    {
        [, $stdout] = $this->runDemo();

        // Nothing failed, so the Ch 6 buffer stays empty — reflections are for
        // failures, not a log of everything that happened.
        self::assertStringContainsString('Experience Buffer reflections written (0):', $stdout);
    }

    public function testTheGoalCanBeGivenOnTheCommandLine(): void
    {
        [$exitCode, $stdout] = $this->runDemo('Summarise the Outer Space Treaty in one paragraph.');

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Goal: Summarise the Outer Space Treaty in one paragraph.', $stdout);
    }
}
