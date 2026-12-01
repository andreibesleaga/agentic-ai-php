<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Integration;

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryCapabilities;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryServerFactory;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FailingSummarizer;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FixedClock;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\TelemetryFixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/FrameRecorder.php';
require_once __DIR__ . '/../Support/FailingSummarizer.php';
require_once __DIR__ . '/../Support/TelemetryFixture.php';

/**
 * The §12.9 acceptance criteria (Table 12-4) at the protocol level, in-process:
 * real `Server`, real attribute discovery, real schema validation, real JSON-RPC
 * frames — just no subprocess, so these run in milliseconds and can inject a
 * failing collaborator. The process boundary itself is covered in `tests/E2E`.
 */
final class McpProtocolTest extends TestCase
{
    #[Test]
    public function a_the_tool_is_advertised_with_a_schema_derived_from_the_php_signature(): void
    {
        $tools = $this->resultOf($this->exchange([TelemetryFixture::listTools()]))['tools'] ?? null;

        self::assertIsArray($tools);
        self::assertCount(1, $tools);

        $tool = $tools[0];
        self::assertIsArray($tool);
        self::assertSame(TelemetryCapabilities::TOOL_NAME, $tool['name']);
        self::assertSame(TelemetryCapabilities::TOOL_DESCRIPTION, $tool['description']);

        $schema = $tool['inputSchema'];
        self::assertIsArray($schema);
        self::assertSame('object', $schema['type']);
        self::assertSame('string', $schema['properties']['customerId']['type']);
        self::assertSame(5, $schema['properties']['customerId']['minLength']);
        self::assertSame('boolean', $schema['properties']['includeBilling']['type']);
        self::assertSame(['customerId'], $schema['required']);
    }

    #[Test]
    public function b_the_happy_path_returns_the_summary_and_the_json_payload(): void
    {
        $frames = $this->exchange([
            TelemetryFixture::callTool(['customerId' => TelemetryFixture::CUSTOMER_ID, 'includeBilling' => true]),
        ]);

        $result = $this->resultOf($frames);
        self::assertFalse($result['isError']);

        $content = $result['content'];
        self::assertIsArray($content);
        self::assertCount(2, $content);
        self::assertSame(
            'Customer CUST-12345 is on the Enterprise plan with 142 active seats.',
            $content[0]['text'],
        );

        $payload = json_decode((string) $content[1]['text'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(
            [
                'customerId' => TelemetryFixture::CUSTOMER_ID,
                'plan' => 'Enterprise',
                'activeSeats' => 142,
                'lastSeenAt' => FixedClock::NOW,
                'billing' => ['mrr' => 9_800, 'currency' => 'USD'],
            ],
            $payload,
        );
    }

    #[Test]
    public function b_include_billing_defaults_to_false_and_drops_the_block(): void
    {
        $frames = $this->exchange([
            TelemetryFixture::callTool(['customerId' => TelemetryFixture::CUSTOMER_ID]),
        ]);

        $content = $this->resultOf($frames)['content'];
        self::assertIsArray($content);
        $payload = json_decode((string) $content[1]['text'], true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($payload);
        self::assertArrayNotHasKey('billing', $payload);
    }

    #[Test]
    public function b_a_customer_id_shorter_than_five_is_rejected_before_the_handler_runs(): void
    {
        $fixture = new TelemetryFixture();
        $frames = $fixture->exchange([
            TelemetryFixture::callTool(['customerId' => TelemetryFixture::TOO_SHORT_CUSTOMER_ID]),
        ]);

        // Unlike the TypeScript SDK, mcp/sdk answers a schema violation with a
        // JSON-RPC error (-32602), not an in-band `isError` result. See the
        // README's "Simplifications vs the TypeScript version".
        $error = $frames[1]['error'];
        self::assertIsArray($error);
        self::assertSame(-32602, $error['code']);
        self::assertStringContainsString('customerId', (string) $error['message']);
        self::assertStringContainsString('at least 5 characters', (string) $error['message']);

        // And the handler never ran, so it never logged a fetch.
        self::assertSame('', $fixture->diagnostics());
    }

    #[Test]
    public function b_a_failing_collaborator_comes_back_in_band_as_is_error(): void
    {
        $frames = $this->exchange(
            [TelemetryFixture::callTool(['customerId' => TelemetryFixture::CUSTOMER_ID])],
            new FailingSummarizer(),
        );

        $result = $this->resultOf($frames);
        self::assertTrue($result['isError']);

        $content = $result['content'];
        self::assertIsArray($content);
        self::assertSame('Error: ' . FailingSummarizer::MESSAGE, $content[0]['text']);
    }

    #[Test]
    public function c_diagnostics_never_reach_the_json_rpc_stream(): void
    {
        $fixture = new TelemetryFixture();
        $frames = $fixture->exchange([
            TelemetryFixture::callTool(['customerId' => TelemetryFixture::CUSTOMER_ID]),
        ]);

        // Every byte the server "wrote" was a decodable JSON-RPC frame — a stray
        // echo would have failed the decode in TelemetryFixture. The other half
        // of the discipline: the diagnostic went to the diagnostics stream.
        self::assertCount(2, $frames);
        self::assertStringContainsString('[telemetry] fetch start', $fixture->diagnostics());
    }

    #[Test]
    public function d_the_handshake_announces_the_server_identity_and_instructions(): void
    {
        $frames = (new TelemetryFixture())->exchange([]);

        $result = $frames[0]['result'];
        self::assertIsArray($result);
        self::assertSame(TelemetryServerFactory::SERVER_NAME, $result['serverInfo']['name']);
        self::assertSame(TelemetryServerFactory::SERVER_VERSION, $result['serverInfo']['version']);
        self::assertSame(TelemetryServerFactory::INSTRUCTIONS, $result['instructions']);
        self::assertArrayHasKey('tools', $result['capabilities']);
    }

    /**
     * @param list<array<string, mixed>> $requests
     *
     * @return list<array<string, mixed>>
     */
    private function exchange(array $requests, ?FailingSummarizer $summarizer = null): array
    {
        return (new TelemetryFixture($summarizer))->exchange($requests);
    }

    /**
     * The result object of the second frame — frame 0 is always the initialize
     * response, so the request under test is always frame 1.
     *
     * @param list<array<string, mixed>> $frames
     *
     * @return array<string, mixed>
     */
    private function resultOf(array $frames): array
    {
        self::assertArrayHasKey(1, $frames, 'the server did not answer the request');
        $result = $frames[1]['result'] ?? null;
        self::assertIsArray($result, 'expected a result, got: ' . json_encode($frames[1]));

        /** @var array<string, mixed> $result */
        return $result;
    }
}
