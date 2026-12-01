<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\E2E;

use AgenticAi\Ch12\EnterpriseTelemetry\EnvClock;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryCapabilities;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryDemo;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryServerFactory;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FixedClock;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\RecordingLogger;
use Mcp\Client\Client;
use Mcp\Client\Exception\RequestException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/RecordingLogger.php';

/**
 * The process boundary: the official SDK client really spawns `src/server.php`
 * over stdio and really speaks JSON-RPC to it.
 *
 * Hermetic by construction. `proc_open()` receives an explicit environment
 * array — the allowlist plus `TELEMETRY_FAKE_NOW` — so the child can neither
 * see an `OPENROUTER_API_KEY` from your shell nor read a wall clock, and every
 * assertion below is exact. No sleeps and no ports: the `initialize` handshake
 * *is* the readiness signal, and `disconnect()` terminates the child on the
 * failure path too.
 */
final class StdioSpawnTest extends TestCase
{
    private RecordingLogger $logger;

    private Client $client;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
        $this->client = TelemetryDemo::client($this->logger);
        $this->client->connect(TelemetryDemo::transport(
            TelemetryDemo::childEnvironment([EnvClock::FAKE_NOW_ENV_VAR => FixedClock::NOW]),
            $this->logger,
        ));
    }

    protected function tearDown(): void
    {
        $this->client->disconnect();
    }

    #[Test]
    public function it_negotiates_capabilities_with_the_spawned_server(): void
    {
        $serverInfo = $this->client->getServerInfo();

        self::assertNotNull($serverInfo);
        self::assertSame(TelemetryServerFactory::SERVER_NAME, $serverInfo->name);
        self::assertSame(TelemetryServerFactory::INSTRUCTIONS, $this->client->getInstructions());
    }

    #[Test]
    public function it_lists_the_one_tool_over_the_wire(): void
    {
        $tools = $this->client->listTools()->tools;

        self::assertCount(1, $tools);
        self::assertSame(TelemetryCapabilities::TOOL_NAME, $tools[0]->name);
        self::assertSame(5, $tools[0]->inputSchema['properties']['customerId']['minLength']);
    }

    #[Test]
    public function it_calls_the_tool_and_gets_both_content_parts_back(): void
    {
        $result = $this->fetch(['includeBilling' => true]);

        self::assertFalse($result->isError);
        self::assertCount(2, $result->content);

        [$summary, $payload] = $result->content;
        self::assertInstanceOf(TextContent::class, $summary);
        self::assertInstanceOf(TextContent::class, $payload);
        self::assertSame(
            'Customer CUST-12345 is on the Enterprise plan with 142 active seats.',
            $summary->text,
        );

        // The pinned clock reached the child, so the payload is exact.
        self::assertSame($this->expectedPayload(), json_decode(
            (string) $payload->text,
            true,
            512,
            \JSON_THROW_ON_ERROR,
        ));
    }

    /** @return array<string, mixed> */
    private function expectedPayload(): array
    {
        return [
            'customerId' => TelemetryDemo::DEFAULT_CUSTOMER_ID,
            'plan' => 'Enterprise',
            'activeSeats' => 142,
            'lastSeenAt' => FixedClock::NOW,
            'billing' => ['mrr' => 9_800, 'currency' => 'USD'],
        ];
    }

    /** @param array<string, mixed> $extraArguments */
    private function fetch(array $extraArguments = []): CallToolResult
    {
        return $this->client->callTool(
            TelemetryCapabilities::TOOL_NAME,
            ['customerId' => TelemetryDemo::DEFAULT_CUSTOMER_ID, ...$extraArguments],
        );
    }

    #[Test]
    public function it_rejects_a_customer_id_shorter_than_five(): void
    {
        $this->expectException(RequestException::class);

        $this->client->callTool(TelemetryCapabilities::TOOL_NAME, ['customerId' => 'x']);
    }

    #[Test]
    public function the_servers_diagnostics_arrive_on_stderr_not_on_stdout(): void
    {
        $this->fetch();

        // Every stdout byte that reached the client parsed as framed JSON-RPC —
        // a stray echo in the handler would have broken the parser long before
        // here. The other half of the discipline is that the diagnostics really
        // did land on stderr, which the transport republishes as a log record.
        $transcript = $this->logger->transcript();
        self::assertStringContainsString(TelemetryServerFactory::READY_MESSAGE, $transcript);
        self::assertStringContainsString('[telemetry] fetch start', $transcript);
    }
}
