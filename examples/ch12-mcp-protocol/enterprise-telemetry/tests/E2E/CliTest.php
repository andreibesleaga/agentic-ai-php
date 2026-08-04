<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\E2E;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `bin/main.php` as a process: two processes deep, because the demo client
 * itself spawns the server. Keyless, and with the clock pinned the whole
 * transcript is byte-exact.
 */
final class CliTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    /** Cleared from the child so a populated developer shell behaves like CI. */
    private const array PROVIDER_KEYS = [
        'ANTHROPIC_API_KEY',
        'OPENAI_API_KEY',
        'OPENROUTER_API_KEY',
        'GEMINI_API_KEY',
        'GOOGLE_API_KEY',
        'FIRECRAWL_API_KEY',
        'TAVILY_API_KEY',
    ];

    #[Test]
    public function it_exits_zero_and_prints_the_round_trip(): void
    {
        [$status, $stdout] = $this->execute('CUST-90210');

        self::assertSame(0, $status, $stdout);
        self::assertStringContainsString('Discovered tools:', $stdout);
        self::assertStringContainsString('fetch_customer_telemetry', $stdout);
        self::assertStringContainsString('"minLength":5', $stdout);
        self::assertStringContainsString('isError: false', $stdout);
        self::assertStringContainsString(
            'Customer CUST-90210 is on the Enterprise plan with 142 active seats.',
            $stdout,
        );
        self::assertStringContainsString('"lastSeenAt": "2026-01-15T09:30:00Z"', $stdout);
    }

    #[Test]
    public function it_defaults_to_the_documented_customer_id(): void
    {
        [$status, $stdout] = $this->execute(null);

        self::assertSame(0, $status, $stdout);
        self::assertStringContainsString('"customerId": "CUST-12345"', $stdout);
    }

    /** @return array{0: int, 1: string} */
    private function execute(?string $customerId): array
    {
        $command = escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg(self::ENTRY_POINT);
        if ($customerId !== null) {
            $command .= ' ' . escapeshellarg($customerId);
        }

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, null, $this->environment());
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertStringNotContainsString('Fatal error', $stderr);

        return [$status, $stdout];
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $environment = ['TELEMETRY_FAKE_NOW' => '2026-01-15T09:30:00Z'];
        foreach (['HOME', 'PATH', 'SHELL', 'TERM', 'USER', 'LOGNAME'] as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $environment[$name] = $value;
            }
        }
        foreach (self::PROVIDER_KEYS as $key) {
            unset($environment[$key]);
        }

        return $environment;
    }
}
