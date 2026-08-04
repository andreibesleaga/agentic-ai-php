<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Models\DataPart;
use A2A\Models\Message;
use A2A\Models\TextPart;
use AgenticAi\Ch11\ConciergeVendor\Exception\DiscoveryFailedException;
use GuzzleHttp\ClientInterface;
use Ramsey\Uuid\Uuid;

/**
 * Port of `runConcierge()` in `src/concierge.ts`.
 *
 * Three steps, in the order §11.8 puts them:
 *  1. discovery — fetch `/.well-known/agent-card.json` (unauthenticated) and
 *     check the Card really advertises `inventory_check` over JSON-RPC;
 *  2. a typed `message/stream` Message sent to the Card's own endpoint;
 *  3. consume the SSE stream until the Task reaches a terminal state.
 *
 * Nothing here knows the Vendor's URL layout — every address comes off the
 * Card. That is the property discovery exists for, and it is why this client
 * works unchanged against the TypeScript Vendor.
 */
final class ConciergeClient
{
    /** The user-facing prompt text, verbatim from concierge.ts. */
    public const string MESSAGE_TEXT = 'Check inventory and lead time for the requested SKU.';

    /** Same default SKU the TypeScript CLI uses. */
    public const string DEFAULT_PRODUCT_ID = 'SKU-42';

    private const string CARD_PATH = '/.well-known/agent-card.json';

    /** @param (\Closure(string): void)|null $log receives the progress lines concierge.ts prints */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $bearer,
        private readonly ClientInterface $http,
        private readonly ?\Closure $log = null,
    ) {
    }

    public function run(string $productId): ConciergeResult
    {
        $card = $this->fetchAgentCard();
        $rpcUrl = self::resolveJsonRpcUrl($card);
        $name = $card['name'] ?? '';

        $this->say(sprintf(
            'Discovered Agent Card → %s | Skill: %s',
            is_string($name) ? $name : '',
            VendorCard::SKILL_ID,
        ));

        $collector = new StreamEventCollector($this->log);
        BearerStreamingClient::forCard($card, $this->bearer, $this->http)
            ->sendMessageStream($rpcUrl, self::buildMessage($productId), $collector);

        return $collector->result();
    }

    /** @return array<string, mixed> */
    private function fetchAgentCard(): array
    {
        $url = rtrim($this->baseUrl, '/') . self::CARD_PATH;
        $response = $this->http->request('GET', $url, ['http_errors' => false]);

        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new DiscoveryFailedException("Agent Card fetch failed: {$status}");
        }

        $card = json_decode((string) $response->getBody(), true);
        if (!is_array($card)) {
            throw new DiscoveryFailedException('Agent Card is not a JSON object');
        }

        /** @var array<string, mixed> $card */
        return $card;
    }

    /** @param array<string, mixed> $card */
    private static function resolveJsonRpcUrl(array $card): string
    {
        if (!self::advertisesSkill($card, VendorCard::SKILL_ID)) {
            throw new DiscoveryFailedException('Vendor does not expose inventory_check skill');
        }

        $interfaces = $card['additionalInterfaces'] ?? [];
        foreach (is_array($interfaces) ? $interfaces : [] as $interface) {
            if (!is_array($interface) || ($interface['transport'] ?? null) !== VendorCard::JSONRPC_TRANSPORT) {
                continue;
            }
            if (is_string($interface['url'] ?? null)) {
                return $interface['url'];
            }
        }

        throw new DiscoveryFailedException('Vendor does not advertise a JSON-RPC interface');
    }

    /** @param array<string, mixed> $card */
    private static function advertisesSkill(array $card, string $skillId): bool
    {
        $skills = $card['skills'] ?? [];
        foreach (is_array($skills) ? $skills : [] as $skill) {
            if (is_array($skill) && ($skill['id'] ?? null) === $skillId) {
                return true;
            }
        }

        return false;
    }

    private static function buildMessage(string $productId): Message
    {
        return new Message(Uuid::uuid4()->toString(), 'user', [
            new TextPart(self::MESSAGE_TEXT),
            new DataPart(['productId' => $productId]),
        ]);
    }

    private function say(string $line): void
    {
        if ($this->log !== null) {
            ($this->log)($line);
        }
    }
}
