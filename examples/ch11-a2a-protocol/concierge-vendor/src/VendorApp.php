<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\A2AProtocol_v030;
use A2A\Models\v030\AgentCard;
use A2A\Storage\Storage;
use A2A\TaskManager;

/**
 * The Vendor agent, assembled but not yet plugged into a transport.
 *
 * Everything below the wire lives here — the SDK's JSON-RPC engine, its handler
 * registry, its task store and the streaming pipeline — with array in / array
 * out, so the whole protocol surface except SSE is testable in-process without
 * a socket. `bin/vendor.php` is the thin `php -S` router that adds the HTTP
 * verbs, the bearer gate and the agent-card route on top.
 *
 * `message/stream` is the exception: the SDK's `SSEStreamer` is a deliberate
 * no-op under the CLI SAPI, so streaming only produces bytes inside a real
 * `php -S` process. That is what `tests/E2ETest.php` boots.
 */
final class VendorApp
{
    private function __construct(
        private readonly A2AProtocol_v030 $protocol,
        private readonly AgentCard $card,
    ) {
    }

    /**
     * @param string $baseUrl e.g. `http://127.0.0.1:8080` — the Agent Card
     *                        advertises its own address, so the port the server
     *                        actually bound has to reach this far
     */
    public static function create(string $baseUrl, Llm $llm): self
    {
        $card = VendorCard::forBaseUrl($baseUrl);
        $executor = new InventoryAgentExecutor(new InventoryReport($llm));

        $protocol = new A2AProtocol_v030(
            agentCard: $card,
            // In-memory task store: the default is a file cache under /tmp,
            // which would leak state between test runs and between examples.
            taskManager: new TaskManager(new Storage('array')),
            agentExecutor: $executor,
        );
        // The same executor serves the non-streaming `message/send` path.
        $protocol->addMessageHandler($executor);

        return new self($protocol, $card);
    }

    /**
     * The body served at `GET /.well-known/agent-card.json`.
     *
     * @return array<string, mixed>
     */
    public function agentCard(): array
    {
        /** @var array<string, mixed> $card */
        $card = $this->card->toArray();

        return $card;
    }

    /**
     * @param  array<string, mixed> $request a decoded JSON-RPC 2.0 request
     * @return array<string, mixed> the JSON-RPC response; empty for
     *                              `message/stream`, whose output is SSE
     */
    public function handle(array $request): array
    {
        /** @var array<string, mixed> $response */
        $response = $this->protocol->handleRequest($request);

        return $response;
    }
}
