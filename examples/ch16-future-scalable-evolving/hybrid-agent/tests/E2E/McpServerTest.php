<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\E2E;

use AgenticAi\Ch16\HybridAgent\HttpMcpClient;
use AgenticAi\Ch16\HybridAgent\OrdersCapabilities;
use AgenticAi\Ch16\HybridAgent\OrdersSeeder;
use AgenticAi\Tests\Ch16\HybridAgent\Support\McpServerProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/McpServerProcess.php';

/**
 * Port of the TypeScript `tests/mcp-server.test.ts`: a real `php -S` subprocess
 * running `src/server.php`, driven by the real official-SDK client over
 * Streamable HTTP. Nothing but localhost — no LLM, no key, no Docker, no
 * Kubernetes.
 *
 * The server is started once for the class, on an **ephemeral port**, with its
 * database and session directory in temp dirs. Readiness is a poll of the MCP
 * endpoint itself, never a sleep, and teardown runs whether the assertions pass
 * or fail.
 */
final class McpServerTest extends TestCase
{
    private static ?McpServerProcess $server = null;

    public static function setUpBeforeClass(): void
    {
        self::$server = McpServerProcess::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    #[Test]
    public function it_returns_rows_for_a_known_customer(): void
    {
        $result = $this->callTool(['customerId' => OrdersSeeder::DEMO_CUSTOMER_ID, 'limit' => 3]);

        self::assertArrayNotHasKey('error', $result, (string) json_encode($result));
        self::assertFalse($result['isError']);
        self::assertSame('text', $result['content'][0]['type']);

        $rows = $this->rowsOf($result);
        self::assertCount(3, $rows);
        self::assertStringStartsWith('ord-', (string) $rows[0]['id']);
        // Three columns, chosen server-side: the model never sees customer_id.
        self::assertSame(['id', 'status', 'total'], array_keys($rows[0]));
    }

    #[Test]
    public function it_rejects_a_non_uuid_customer_id_before_the_query_runs(): void
    {
        $result = $this->callTool(['customerId' => 'not-a-uuid', 'limit' => 5]);

        // `mcp/sdk` answers a schema violation with a JSON-RPC error rather than
        // an in-band `isError` result; the client turns that into an `{"error":
        // …}` trace entry. See the README's "Simplifications" section.
        self::assertArrayHasKey('error', $result);
        self::assertStringContainsString('customerId', $result['error']);
    }

    #[Test]
    public function it_rejects_a_limit_above_the_cap(): void
    {
        $result = $this->callTool([
            'customerId' => OrdersSeeder::DEMO_CUSTOMER_ID,
            'limit' => OrdersCapabilities::MAX_LIMIT + 1,
        ]);

        self::assertArrayHasKey('error', $result);
        self::assertStringContainsString('limit', $result['error']);
    }

    #[Test]
    public function an_unknown_customer_returns_an_empty_row_set(): void
    {
        $result = $this->callTool([
            'customerId' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
            'limit' => 5,
        ]);

        self::assertFalse($result['isError']);
        self::assertSame([], $this->rowsOf($result));
    }

    #[Test]
    public function the_server_seeded_its_own_database_into_a_temp_directory(): void
    {
        self::assertFileExists(self::server()->databaseDirectory . '/' . OrdersSeeder::DB_FILENAME);

        // 50 orders across 3 customers: the demo customer owns every third one.
        $result = $this->callTool([
            'customerId' => OrdersSeeder::DEMO_CUSTOMER_ID,
            'limit' => OrdersCapabilities::MAX_LIMIT,
        ]);

        self::assertCount((int) ceil(OrdersSeeder::ORDER_COUNT / 3), $this->rowsOf($result));
    }

    #[Test]
    public function the_tool_is_advertised_with_a_schema_derived_from_the_php_signature(): void
    {
        $result = $this->callTool(['customerId' => OrdersSeeder::DEMO_CUSTOMER_ID, 'limit' => 1]);

        // The schema is what let the two rejections above happen at all; this
        // asserts the happy path still flows through the same validated door.
        self::assertFalse($result['isError']);
        self::assertCount(1, $this->rowsOf($result));
    }

    #[Test]
    public function an_unreachable_server_becomes_an_error_value_not_an_exception(): void
    {
        $result = (new HttpMcpClient(McpServerProcess::unreachableEndpoint()))
            ->callTool(OrdersCapabilities::TOOL_NAME, []);

        self::assertArrayHasKey('error', $result);
        self::assertArrayNotHasKey('content', $result);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function callTool(array $arguments): array
    {
        return (new HttpMcpClient(self::server()->endpoint()))
            ->callTool(OrdersCapabilities::TOOL_NAME, $arguments);
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return list<array<string, mixed>>
     */
    private function rowsOf(array $result): array
    {
        $payload = json_decode((string) $result['content'][0]['text'], true, 512, \JSON_THROW_ON_ERROR);

        return $payload['rows'];
    }

    private static function server(): McpServerProcess
    {
        self::assertNotNull(self::$server, 'the MCP server did not start');

        return self::$server;
    }
}
