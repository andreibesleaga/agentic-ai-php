<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\E2E;

use AgenticAi\Ch16\HybridAgent\HybridAgentCli;
use AgenticAi\Ch16\HybridAgent\OrdersSeeder;
use AgenticAi\Tests\Ch16\HybridAgent\Support\McpServerProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/McpServerProcess.php';

/**
 * `bin/main.php` as a process.
 *
 * The child's environment is an explicit allowlist with every provider key
 * removed, so a developer shell with a real key behaves exactly like CI: the
 * offline planner runs, the output is deterministic, and the exit code is 0.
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
    public function it_exits_zero_with_no_keys_and_no_mcp_server(): void
    {
        // Nothing is listening on this port, which is the interesting part: an
        // unreachable MCP server degrades to a trace entry, not a crash.
        [$status, $stdout] = $this->execute([], McpServerProcess::unreachableEndpoint());

        self::assertSame(0, $status, $stdout);
        self::assertStringContainsString('mode: offline (deterministic planner)', $stdout);
        self::assertStringContainsString('"ok": true', $stdout);
        self::assertStringContainsString('"error":', $stdout);
        self::assertStringContainsString('"stdout": "done\n"', $stdout);
    }

    #[Test]
    public function it_uses_the_documented_default_goal_when_given_no_arguments(): void
    {
        [$status, $stdout] = $this->execute([], McpServerProcess::unreachableEndpoint());

        self::assertSame(0, $status, $stdout);
        self::assertStringContainsString('goal: ' . HybridAgentCli::DEFAULT_GOAL, $stdout);
    }

    #[Test]
    public function it_joins_its_arguments_into_the_goal(): void
    {
        [$status, $stdout] = $this->execute(['fetch', 'the', 'orders'], McpServerProcess::unreachableEndpoint());

        self::assertSame(0, $status, $stdout);
        self::assertStringContainsString('goal: fetch the orders', $stdout);
    }

    #[Test]
    public function it_returns_real_rows_when_the_mcp_server_is_running(): void
    {
        $server = McpServerProcess::start();

        try {
            [$status, $stdout] = $this->execute([], $server->endpoint());
        } finally {
            $server->stop();
        }

        self::assertSame(0, $status, $stdout);
        self::assertStringNotContainsString('"error":', $stdout);
        self::assertStringContainsString('ord-0000', $stdout);
        self::assertStringContainsString(OrdersSeeder::DEMO_CUSTOMER_ID, $stdout);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{0: int, 1: string}
     */
    private function execute(array $arguments, string $endpoint): array
    {
        $command = [\PHP_BINARY, self::ENTRY_POINT, ...$arguments];
        $pipes = [];
        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            sys_get_temp_dir(),
            $this->environment($endpoint),
        );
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
    private function environment(string $endpoint): array
    {
        $environment = ['MCP_ENDPOINT' => $endpoint];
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
