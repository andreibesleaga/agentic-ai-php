<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\E2E;

use PHPUnit\Framework\TestCase;

/**
 * The process boundary: `php bin/main.php` with every provider key actively
 * unset must exit 0 and print the full three-agent report.
 */
final class CliSmokeTest extends TestCase
{
    public function testItExitsZeroAndPrintsTheApprovedRedesignWithNoApiKey(): void
    {
        [$status, $output] = $this->runCli();

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('mode: offline (canned fixture)', $output);
        self::assertStringContainsString('Agent 1: Analyzing Image & Specs', $output);
        self::assertStringContainsString('Agent 2: Generating Green Proposals', $output);
        self::assertStringContainsString('Agent 3 & 4: FDA Audit & Final Synthesis', $output);
        self::assertStringContainsString('Alu-Alu cold-form laminate', $output);
    }

    public function testTheReportItPrintsIsValidJson(): void
    {
        [, $output] = $this->runCli();

        $json = substr($output, (int) strpos($output, "\n{") + 1);
        $decoded = json_decode($json, true);

        self::assertIsArray($decoded);
        self::assertArrayHasKey('originalState', $decoded);
        self::assertArrayHasKey('rejectedProposals', $decoded);
        self::assertArrayHasKey('approvedRedesign', $decoded);
    }

    /** @return array{int, string} */
    private function runCli(): array
    {
        $command = sprintf(
            'env -u GOOGLE_API_KEY -u GEMINI_API_KEY -u GEMINI_MODEL %s %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(dirname(__DIR__, 2) . '/bin/main.php'),
        );

        $output = [];
        $status = 0;
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }
}
