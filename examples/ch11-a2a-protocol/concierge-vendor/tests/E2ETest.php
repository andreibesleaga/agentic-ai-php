<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\ConciergeClient;
use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;
use AgenticAi\Ch11\ConciergeVendor\VendorProcess;
use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Process-boundary tier: a real `php -S` Vendor on an OS-assigned port.
 *
 * Everything asserted here is invisible in-process — the SDK's `SSEStreamer`
 * returns early under the CLI SAPI, and the bearer gate lives in the router
 * rather than in the JSON-RPC engine. Port of `src/test.ts`.
 *
 * The server is started once for the class, readiness is decided by polling the
 * Agent Card (never by sleeping), and it is torn down in
 * `tearDownAfterClass()` so a failing assertion still releases the port.
 */
#[CoversClass(VendorProcess::class)]
#[CoversClass(ConciergeClient::class)]
final class E2ETest extends TestCase
{
    private const string BEARER = 'e2e-token';

    private static ?VendorProcess $vendor = null;

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is unavailable, so php -S cannot be booted');
        }

        // Blank the provider keys so the Vendor stays offline even when the
        // developer's shell exports one (the keyless suite opens no sockets
        // beyond this local server).
        self::$vendor = VendorProcess::start(self::BEARER, environment: [
            'OPENROUTER_API_KEY' => '',
            'OPENAI_API_KEY' => '',
            'ANTHROPIC_API_KEY' => '',
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        self::$vendor?->stop();
        self::$vendor = null;
    }

    private static function vendor(): VendorProcess
    {
        self::assertNotNull(self::$vendor);

        return self::$vendor;
    }

    /**
     * @param  array<string, string> $headers
     * @return array{status: int, body: string}
     */
    private static function post(string $body, array $headers): array
    {
        $header = '';
        foreach ($headers as $name => $value) {
            $header .= "{$name}: {$value}\r\n";
        }

        $stream = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => $header,
            'content' => $body,
            'timeout' => 10,
            'ignore_errors' => true,
        ]]);

        $response = @file_get_contents(self::vendor()->baseUrl() . '/a2a', false, $stream);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return ['status' => $status, 'body' => is_string($response) ? $response : ''];
    }

    private static function streamRequest(string $productId = 'SKU-42'): string
    {
        return (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'message/stream',
            'params' => ['message' => [
                'messageId' => 'm-1',
                'role' => 'user',
                'parts' => [['kind' => 'data', 'data' => ['productId' => $productId]]],
            ]],
        ]);
    }

    public function test_the_agent_card_is_public_and_advertises_the_bound_port(): void
    {
        $body = file_get_contents(self::vendor()->agentCardUrl());
        self::assertIsString($body);

        $card = json_decode($body, true);
        self::assertIsArray($card);
        self::assertSame('Vendor Inventory Agent', $card['name']);
        self::assertSame(
            'http://127.0.0.1:' . self::vendor()->port . '/a2a',
            $card['url'],
            'the Card must advertise the port the server actually bound',
        );
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function unauthenticatedHeaders(): iterable
    {
        yield 'no Authorization header' => [['Content-Type' => 'application/json']];
        yield 'wrong token' => [[
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer wrong-token',
        ]];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('unauthenticatedHeaders')]
    public function test_the_rpc_endpoint_rejects_unauthenticated_calls(array $headers): void
    {
        $response = self::post(self::streamRequest(), $headers);

        self::assertSame(401, $response['status']);
        self::assertSame('{"error":"unauthorized"}', $response['body']);
    }

    public function test_a_body_that_is_not_json_is_rejected_before_the_rpc_engine(): void
    {
        $response = self::post('not json at all', [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . self::BEARER,
        ]);

        self::assertSame(400, $response['status']);
        self::assertSame('{"error":"invalid json"}', $response['body']);
    }

    public function test_a_body_over_one_mebibyte_is_refused_with_413(): void
    {
        $response = self::post(str_repeat('a', 1_048_577), [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . self::BEARER,
        ]);

        self::assertSame(413, $response['status']);
        self::assertSame('{"error":"payload too large"}', $response['body']);
    }

    /** @return list<array<string, mixed>> the `result` of every JSON-RPC envelope in the stream */
    private static function streamEvents(): array
    {
        $response = self::post(self::streamRequest(), [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . self::BEARER,
            'Accept' => 'text/event-stream',
        ]);

        self::assertSame(200, $response['status']);

        $events = [];
        foreach (explode("\n\n", trim($response['body'])) as $frame) {
            $payload = self::dataLineOf($frame);
            $decoded = $payload === '' ? null : json_decode($payload, true);
            if (is_array($decoded) && is_array($decoded['result'] ?? null)) {
                $events[] = $decoded['result'];
            }
        }

        return $events;
    }

    public function test_message_stream_emits_working_then_the_artifact_then_completed(): void
    {
        $events = self::streamEvents();

        self::assertCount(3, $events, 'working, artifact-update, completed');
        self::assertSame('status-update', $events[0]['kind']);
        self::assertSame('working', $events[0]['status']['state']);
        self::assertSame('artifact-update', $events[1]['kind']);
        self::assertSame('inventory-status', $events[1]['artifact']['name']);
        self::assertSame('status-update', $events[2]['kind']);
        self::assertSame('completed', $events[2]['status']['state']);
    }

    public function test_every_streamed_frame_belongs_to_the_same_server_generated_task(): void
    {
        $taskIds = array_unique(array_column(self::streamEvents(), 'taskId'));

        self::assertCount(1, $taskIds);
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            (string) reset($taskIds),
        );
    }

    public function test_the_stream_is_framed_on_blank_lines_and_ends_with_the_sdk_close_frame(): void
    {
        $body = self::post(self::streamRequest(), [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . self::BEARER,
        ])['body'];

        self::assertStringStartsWith("event: task-status\ndata: {", $body);
        self::assertStringEndsWith("event: close\ndata: \n\n", $body);
    }

    public function test_the_concierge_completes_a_full_round_trip_against_the_running_vendor(): void
    {
        $lines = [];
        $client = new ConciergeClient(
            self::vendor()->baseUrl(),
            self::BEARER,
            new Client(),
            static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        );

        $result = $client->run('SKU-42');

        self::assertSame(['working', 'completed'], $result->observedStates);
        self::assertSame('Stock for SKU-42: 42 units, 3-day lead time.', $result->text());
        self::assertSame(
            ['productId' => 'SKU-42', 'inStock' => 42, 'leadTimeDays' => 3],
            $result->data(),
        );
        self::assertNotSame('', $result->taskId);
        self::assertSame(
            'Discovered Agent Card → Vendor Inventory Agent | Skill: inventory_check',
            $lines[0],
        );
    }

    public function test_the_concierge_surfaces_the_401_from_the_bearer_gate(): void
    {
        $client = new ConciergeClient(self::vendor()->baseUrl(), 'not-the-token', new Client());

        $this->expectException(StreamFailedException::class);
        $this->expectExceptionMessage('message/stream failed: 401');

        $client->run('SKU-42');
    }

    public function test_an_unknown_path_is_a_404(): void
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
        @file_get_contents(self::vendor()->baseUrl() . '/nope', false, $context);

        self::assertStringContainsString('404', ($http_response_header ?? [''])[0]);
    }

    private static function dataLineOf(string $frame): string
    {
        foreach (explode("\n", $frame) as $line) {
            if (str_starts_with($line, 'data:')) {
                return ltrim(substr($line, 5));
            }
        }

        return '';
    }
}
