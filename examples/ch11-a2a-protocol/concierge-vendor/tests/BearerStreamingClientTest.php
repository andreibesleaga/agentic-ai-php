<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use A2A\Models\Message;
use AgenticAi\Ch11\ConciergeVendor\BearerStreamingClient;
use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;
use AgenticAi\Ch11\ConciergeVendor\StreamEventCollector;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The streaming client against a canned socket.
 *
 * The Card shape used here is the **TypeScript** Vendor's, not this Vendor's:
 * it has no `version`, which the SDK's AgentCard model requires. That mismatch
 * is a real bug this suite caught by running the two implementations against
 * each other, and this is the test that keeps it fixed.
 */
#[CoversClass(BearerStreamingClient::class)]
final class BearerStreamingClientTest extends TestCase
{
    /** Exactly what `tsx src/vendor.ts` serves — note the absent `version`. */
    private const array TYPESCRIPT_CARD = [
        'name' => 'Vendor Inventory Agent',
        'description' => 'Reports stock levels and lead times for SKUs in our catalog.',
        'protocolVersion' => '1.0.0',
        'url' => 'http://127.0.0.1:8080/a2a',
        'capabilities' => ['streaming' => true, 'pushNotifications' => false],
        'skills' => [[
            'id' => 'inventory_check',
            'name' => 'Inventory Check',
            'description' => 'Look up stock and lead time for a productId.',
            'tags' => ['inventory', 'supply-chain'],
        ]],
    ];

    private const string TYPESCRIPT_STREAM = "data: {\"kind\":\"status-update\",\"taskId\":\"t-1\",\"status\":{\"state\":\"working\"}}\n\n"
        . "data: {\"kind\":\"artifact-update\",\"taskId\":\"t-1\",\"artifact\":{\"name\":\"inventory-status\","
        . "\"parts\":[{\"kind\":\"text\",\"text\":\"Stock for SKU-42: 42 units, 3-day lead time.\"}]}}\n\n"
        . "data: {\"kind\":\"status-update\",\"taskId\":\"t-1\",\"status\":{\"state\":\"completed\"}}\n\n";

    /**
     * @param  list<mixed> $transactions filled with the requests Guzzle sent
     * @return Client
     */
    private static function clientReturning(Response $response, array &$transactions): Client
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($transactions));

        return new Client(['handler' => $stack]);
    }

    private static function message(): Message
    {
        return Message::fromArray([
            'messageId' => 'm-1',
            'role' => 'user',
            'parts' => [['kind' => 'data', 'data' => ['productId' => 'SKU-42']]],
        ]);
    }

    public function test_it_accepts_an_agent_card_that_omits_fields_the_sdk_model_requires(): void
    {
        $transactions = [];
        $http = self::clientReturning(new Response(200, [], self::TYPESCRIPT_STREAM), $transactions);
        $collector = new StreamEventCollector();

        BearerStreamingClient::forCard(self::TYPESCRIPT_CARD, 'dev-token', $http)
            ->sendMessageStream('http://127.0.0.1:8080/a2a', self::message(), $collector);

        $result = $collector->result();
        self::assertSame('t-1', $result->taskId);
        self::assertSame(['working', 'completed'], $result->observedStates);
    }

    public function test_it_presents_the_bearer_token_and_a_json_rpc_message_stream_request(): void
    {
        $transactions = [];
        $http = self::clientReturning(new Response(200, [], self::TYPESCRIPT_STREAM), $transactions);

        BearerStreamingClient::forCard(self::TYPESCRIPT_CARD, 's3cret', $http)
            ->sendMessageStream('http://127.0.0.1:8080/a2a', self::message(), new StreamEventCollector());

        $request = $transactions[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('Bearer s3cret', $request->getHeaderLine('Authorization'));
        self::assertSame('text/event-stream', $request->getHeaderLine('Accept'));

        $body = json_decode((string) $request->getBody(), true);
        self::assertSame('2.0', $body['jsonrpc']);
        self::assertSame('message/stream', $body['method']);
        self::assertSame('SKU-42', $body['params']['message']['parts'][0]['data']['productId']);
    }

    public function test_a_rejected_stream_raises_the_same_failure_the_typescript_client_prints(): void
    {
        $transactions = [];
        $http = self::clientReturning(new Response(401, [], '{"error":"unauthorized"}'), $transactions);

        $this->expectException(StreamFailedException::class);
        $this->expectExceptionMessage('message/stream failed: 401');

        BearerStreamingClient::forCard(self::TYPESCRIPT_CARD, 'wrong', $http)
            ->sendMessageStream('http://127.0.0.1:8080/a2a', self::message(), new StreamEventCollector());
    }
}
