<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use Mcp\Client\Client;
use Mcp\Client\Transport\HttpTransport;
use Mcp\Schema\Result\CallToolResult;

/**
 * Talks to a Streamable-HTTP MCP server through the **official** `mcp/sdk`
 * client. The TypeScript original wraps `@modelcontextprotocol/sdk`'s
 * `StreamableHTTPClientTransport` the same way; neither port hand-rolls JSON-RPC.
 *
 * Each `callTool()` opens a fresh client + transport pair, exactly as the
 * TypeScript does. That is intentional rather than wasteful: one handshake per
 * tool call keeps cross-call client state impossible, which keeps the test
 * surface deterministic.
 *
 * Transport failures come back as `{"error": "…"}` instead of an exception, so a
 * server that is not running shows up honestly in the trace and the run still
 * completes. Tool-level failures already arrive this way from the protocol
 * itself — the server answers with `isError: true`.
 */
final readonly class HttpMcpClient implements McpToolCaller
{
    private const string CLIENT_NAME = 'hybrid-agent';

    private const string CLIENT_VERSION = '0.1.0';

    public function __construct(private string $endpoint)
    {
    }

    public function callTool(string $name, array $args): array
    {
        $client = Client::builder()
            ->setClientInfo(self::CLIENT_NAME, self::CLIENT_VERSION)
            ->build();

        try {
            $client->connect(new HttpTransport($this->endpoint));

            return self::toArray($client->callTool($name, $args));
        } catch (\Throwable $error) {
            // Not a swallowed error: it becomes a visible trace entry the model
            // reads on the next iteration. See the class docblock.
            return ['error' => $error::class . ': ' . $error->getMessage()];
        } finally {
            $this->disconnectQuietly($client);
        }
    }

    /** @return array<string, mixed> */
    private static function toArray(CallToolResult $result): array
    {
        $encoded = json_encode($result, \JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($encoded, true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * Teardown must not turn a successful call into a failure, nor mask the
     * exception that brought us here — hence the deliberately empty catch.
     */
    private function disconnectQuietly(Client $client): void
    {
        try {
            $client->disconnect();
        } catch (\Throwable) {
            // Nothing to clean up beyond the socket the transport already owns.
        }
    }
}
