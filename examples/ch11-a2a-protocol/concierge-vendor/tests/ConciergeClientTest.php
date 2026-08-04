<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\ConciergeClient;
use AgenticAi\Ch11\ConciergeVendor\Exception\DiscoveryFailedException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Discovery is the step that decides whether a task is sent at all, so its
 * failure modes are asserted against canned Cards rather than a live Vendor.
 */
#[CoversClass(ConciergeClient::class)]
final class ConciergeClientTest extends TestCase
{
    private static function clientFor(Response $cardResponse): ConciergeClient
    {
        $http = new Client(['handler' => HandlerStack::create(new MockHandler([$cardResponse]))]);

        return new ConciergeClient('http://vendor.test', 'dev-token', $http);
    }

    public function test_it_fails_when_the_agent_card_cannot_be_fetched(): void
    {
        $this->expectException(DiscoveryFailedException::class);
        $this->expectExceptionMessage('Agent Card fetch failed: 404');

        self::clientFor(new Response(404, [], 'not found'))->run('SKU-42');
    }

    public function test_it_fails_when_the_agent_card_is_not_json(): void
    {
        $this->expectException(DiscoveryFailedException::class);
        $this->expectExceptionMessage('Agent Card is not a JSON object');

        self::clientFor(new Response(200, [], 'welcome to my agent'))->run('SKU-42');
    }

    public function test_it_fails_when_the_vendor_does_not_offer_the_inventory_skill(): void
    {
        $card = ['name' => 'Other Agent', 'skills' => [['id' => 'weather_lookup']]];

        $this->expectException(DiscoveryFailedException::class);
        $this->expectExceptionMessage('Vendor does not expose inventory_check skill');

        self::clientFor(new Response(200, [], (string) json_encode($card)))->run('SKU-42');
    }

    public function test_it_fails_when_the_vendor_advertises_no_json_rpc_interface(): void
    {
        $card = [
            'name' => 'Vendor Inventory Agent',
            'skills' => [['id' => 'inventory_check']],
            'additionalInterfaces' => [['url' => 'grpc://vendor.test', 'transport' => 'GRPC']],
        ];

        $this->expectException(DiscoveryFailedException::class);
        $this->expectExceptionMessage('Vendor does not advertise a JSON-RPC interface');

        self::clientFor(new Response(200, [], (string) json_encode($card)))->run('SKU-42');
    }

    public function test_the_message_text_and_default_sku_match_the_typescript_cli(): void
    {
        self::assertSame(
            'Check inventory and lead time for the requested SKU.',
            ConciergeClient::MESSAGE_TEXT,
        );
        self::assertSame('SKU-42', ConciergeClient::DEFAULT_PRODUCT_ID);
    }
}
