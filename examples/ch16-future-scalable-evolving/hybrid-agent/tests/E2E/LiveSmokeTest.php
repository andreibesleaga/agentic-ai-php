<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\E2E;

use AgenticAi\Ch16\HybridAgent\HttpMcpClient;
use AgenticAi\Ch16\HybridAgent\HybridContext;
use AgenticAi\Ch16\HybridAgent\HybridOrchestrator;
use AgenticAi\Ch16\HybridAgent\HybridResult;
use AgenticAi\Ch16\HybridAgent\LocalSandbox;
use AgenticAi\Ch16\HybridAgent\OrdersSeeder;
use AgenticAi\Ch16\HybridAgent\PlannerFactory;
use AgenticAi\Ch16\HybridAgent\PlannerSettings;
use AgenticAi\Ch16\HybridAgent\ReflectionWriter;
use AgenticAi\Ch16\HybridAgent\RunLimits;
use AgenticAi\Ch16\HybridAgent\SystemClock;
use AgenticAi\Tests\Ch16\HybridAgent\Support\McpServerProcess;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/McpServerProcess.php';

/**
 * The whole loop with a real model behind it and a real MCP server in front of
 * it: OpenRouter plans, the SDK client calls `query_orders`, the sandbox runs
 * whatever the model asked for.
 *
 * Excluded by default (`phpunit.xml` excludes the `live` group). Run it with:
 *
 *     OPENROUTER_API_KEY=… php vendor/bin/phpunit --group live --testsuite ch16
 *
 * Shape only. A model's exact plan is not a contract, so the assertion is "the
 * run completed and something was dispatched", never a particular command.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string GOAL = 'Use the query_orders MCP tool to list 3 orders for customer '
        . OrdersSeeder::DEMO_CUSTOMER_ID . '. Then return done.';

    #[Test]
    public function a_real_model_plans_against_a_real_mcp_server(): void
    {
        $result = $this->liveRun($this->apiKeyOrSkip());

        self::assertTrue($result->isOk(), (string) json_encode($result->toArray()));
        self::assertGreaterThan(0, $result->totalTokens, 'the live planner never billed a token');
        self::assertNotSame([], $result->trace);
    }

    private function liveRun(string $apiKey): HybridResult
    {
        $server = McpServerProcess::start();
        $sandbox = new LocalSandbox();
        $reflections = sys_get_temp_dir() . '/live-reflections-' . bin2hex(random_bytes(6)) . '.jsonl';

        try {
            return (new HybridOrchestrator(new ReflectionWriter(new SystemClock(), $reflections)))->run(
                self::GOAL,
                new HybridContext(
                    PlannerFactory::fromSettings(new PlannerSettings($apiKey)),
                    $sandbox,
                    new HttpMcpClient($server->endpoint()),
                    new RunLimits(20_000, 3),
                ),
            );
        } finally {
            $sandbox->close();
            $server->stop();
            @unlink($reflections);
        }
    }

    private function apiKeyOrSkip(): string
    {
        $apiKey = getenv('OPENROUTER_API_KEY');
        if (!is_string($apiKey) || $apiKey === '') {
            self::markTestSkipped('Set OPENROUTER_API_KEY to run this live smoke test.');
        }

        return $apiKey;
    }
}
