<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\E2E;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The real process boundary: `php bin/main.php`, in a child process, with every
 * provider key scrubbed from the environment.
 *
 * This is the promise the repo makes to a reader who clones it and runs the
 * example before reading anything — so it is asserted, not assumed.
 */
final class CliTest extends TestCase
{
    /** @return array{status: int, stdout: string, stderr: string} */
    private function runCli(string ...$arguments): array
    {
        $command = array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/bin/main.php'], $arguments);
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

        // An explicit, minimal environment: no inherited keys, no .env, no
        // chance of this test quietly going live on a developer machine.
        $process = proc_open($command, $descriptors, $pipes, null, ['PATH' => getenv('PATH') ?: '/usr/bin']);
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        array_map(fclose(...), $pipes);

        return ['status' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    #[Test]
    public function it_exits_zero_offline_with_no_keys_set(): void
    {
        $result = $this->runCli();

        self::assertSame(0, $result['status'], $result['stderr']);
        self::assertStringContainsString('offline (fixtures + template)', $result['stdout']);
        self::assertStringContainsString('Risk Score: 93/100', $result['stdout']);
        self::assertStringContainsString('Final status: complete', $result['stdout']);
    }

    #[Test]
    public function it_takes_the_rejection_branch_out_of_the_gate(): void
    {
        $result = $this->runCli('--decision', 'reject');

        self::assertSame(0, $result['status'], $result['stderr']);
        self::assertStringContainsString('CISO decision: REJECT', $result['stdout']);
        self::assertStringContainsString('Final status: rejected', $result['stdout']);
    }

    #[Test]
    public function it_audits_the_contrasting_vendor(): void
    {
        $result = $this->runCli('--vendor-url', 'https://northwind-secure.example');

        self::assertSame(0, $result['status'], $result['stderr']);
        self::assertStringContainsString('compliance gaps: 0', $result['stdout']);
        self::assertStringContainsString('risk score: 20/100', $result['stdout']);
    }

    #[Test]
    public function its_json_output_is_valid_json(): void
    {
        $result = $this->runCli('--json');
        $start = strpos($result['stdout'], '{');
        self::assertIsInt($start);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode(substr($result['stdout'], $start), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('complete', $decoded['status']);
        self::assertSame(93, $decoded['riskScore']);
        self::assertCount(6, $decoded['messages']);
    }

    #[Test]
    public function it_rejects_an_unknown_decision(): void
    {
        $result = $this->runCli('--decision', 'maybe');

        self::assertSame(1, $result['status']);
        self::assertStringContainsString('usage: main.php', $result['stderr']);
    }

    #[Test]
    public function it_rejects_an_unknown_flag(): void
    {
        $result = $this->runCli('--wat', 'x');

        self::assertSame(1, $result['status']);
    }

    #[Test]
    public function it_rejects_a_flag_with_no_value(): void
    {
        $result = $this->runCli('--vendor-url');

        self::assertSame(1, $result['status']);
    }

    #[Test]
    public function the_same_command_twice_prints_the_same_bytes(): void
    {
        // No clock, no randomness, no UUID thread id — the determinism rule,
        // observed from outside the process.
        self::assertSame($this->runCli()['stdout'], $this->runCli()['stdout']);
    }
}
