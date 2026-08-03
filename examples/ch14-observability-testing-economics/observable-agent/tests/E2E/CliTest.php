<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\E2E;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The process boundary: run `bin/main.php` in a child PHP process with the key
 * actively unset, and check the exit code and the printed trace.
 *
 * This is the repo's keyless-green invariant checked the way CI checks it —
 * as a program that either exits 0 or does not.
 */
final class CliTest extends TestCase
{
    #[Test]
    public function it_exits_zero_with_no_api_key(): void
    {
        [$code, $output] = $this->runCli('What is 2 + 2? End with FINAL: <answer>.');

        self::assertSame(0, $code, $output);
    }

    #[Test]
    public function it_prints_the_three_spans_and_the_result_json(): void
    {
        [, $output] = $this->runCli('a goal');

        self::assertStringContainsString('agent.plan', $output);
        self::assertStringContainsString('verifier.check', $output);
        self::assertStringContainsString('agent.execute', $output);
        self::assertStringContainsString('--- result ---', $output);
        self::assertStringContainsString('"ok": true', $output);
        self::assertStringContainsString('spans:   3', $output);
    }

    #[Test]
    public function it_announces_the_offline_mode_and_the_two_model_roles(): void
    {
        [, $output] = $this->runCli('a goal');

        self::assertStringContainsString('offline deterministic stubs', $output);
        self::assertStringContainsString('different family on purpose', $output);
    }

    /** @return array{int, string} */
    private function runCli(string $goal): array
    {
        $script = dirname(__DIR__, 2) . '/bin/main.php';
        $command = sprintf('%s %s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($script), escapeshellarg($goal));

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        // The key is actively unset in the child's environment, not merely
        // absent from this process — that is what "keyless" has to mean.
        $env = getenv();
        unset($env['OPENROUTER_API_KEY']);

        $process = proc_open($command, $descriptors, $pipes, null, $env);
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    }
}
