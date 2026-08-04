<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Client\StreamingClient;
use A2A\Models\AgentCard;
use A2A\Models\Message;
use A2A\Utils\JsonRpc;
use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;
use GuzzleHttp\ClientInterface;
use Psr\Http\Message\StreamInterface;

/**
 * A bearer-aware {@see StreamingClient}.
 *
 * The SDK's own streaming client is the right shape but cannot reach this
 * Vendor: it sets no `Authorization` header (A2A leaves the security scheme to
 * the deployment, so neither SDK client class has a hook for one) and its
 * `streamRequest()` is private, so there is nothing to wrap — the override is
 * total. It stays a subclass so it is substitutable wherever the SDK expects a
 * `StreamingClient`, and it builds the identical JSON-RPC request through the
 * SDK's own {@see JsonRpc} helper.
 *
 * Two other things change, both because the chapter is about the wire:
 *  - framing is `\n\n`-based ({@see SseFramer}) rather than the parent's
 *    line-at-a-time `fgets()` scan, which cannot see multi-line `data:` frames;
 *  - a non-200 response raises {@see StreamFailedException} with the message
 *    concierge.ts prints, instead of being read as an empty stream.
 */
final class BearerStreamingClient extends StreamingClient
{
    private const int CHUNK_BYTES = 8192;
    private const int TIMEOUT_SECONDS = 30;

    /**
     * The SDK's AgentCard model insists on these four fields. A Card written by
     * another implementation need not carry them all — the TypeScript Vendor's
     * Card has no `version` — and discovering a foreign agent must not be fatal
     * when the streaming path only ever needs the endpoint the Card advertised.
     */
    private const array CARD_DEFAULTS = [
        'name' => '',
        'description' => '',
        'url' => '',
        'version' => '0.0.0',
    ];

    public function __construct(
        AgentCard $agentCard,
        private readonly string $bearer,
        private readonly ClientInterface $http,
    ) {
        parent::__construct($agentCard);
    }

    /**
     * The Concierge only ever holds the Card as the JSON it discovered, so the
     * hydration the parent constructor needs happens here.
     *
     * @param array<string, mixed> $card
     */
    public static function forCard(array $card, string $bearer, ClientInterface $http): self
    {
        return new self(AgentCard::fromArray($card + self::CARD_DEFAULTS), $bearer, $http);
    }

    /**
     * @param callable(array<string, mixed>): void $eventHandler receives one
     *                                                           decoded `data:` payload per SSE frame
     */
    #[\Override]
    public function sendMessageStream(string $agentUrl, Message $message, callable $eventHandler): void
    {
        $request = (new JsonRpc())->createRequest(
            'message/stream',
            ['message' => $message->toArray()],
            1,
        );

        $response = $this->http->request('POST', $agentUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'text/event-stream',
                'Authorization' => 'Bearer ' . $this->bearer,
            ],
            'body' => json_encode($request, JSON_UNESCAPED_SLASHES),
            'stream' => true,
            'http_errors' => false,
            'timeout' => self::TIMEOUT_SECONDS,
        ]);

        $status = $response->getStatusCode();
        if ($status !== 200) {
            // Same message concierge.ts prints, so the failure reads the same
            // in both implementations.
            throw new StreamFailedException("message/stream failed: {$status}");
        }

        self::consume($response->getBody(), $eventHandler);
    }

    /** @param callable(array<string, mixed>): void $eventHandler */
    private static function consume(StreamInterface $body, callable $eventHandler): void
    {
        $framer = new SseFramer();

        while (!$body->eof()) {
            foreach ($framer->feed($body->read(self::CHUNK_BYTES)) as $payload) {
                $event = json_decode($payload, true);
                if (is_array($event)) {
                    /** @var array<string, mixed> $event */
                    $eventHandler($event);
                }
            }
        }
    }
}
