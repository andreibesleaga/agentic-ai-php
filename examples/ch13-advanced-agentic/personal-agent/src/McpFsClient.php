<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Exception\FsToolException;
use Mcp\Client\Client;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Psr\Log\LoggerInterface;

/**
 * The MCP stdio client for this example's own filesystem server — the port of
 * the TypeScript `fs-mcp.ts`.
 *
 * Two details of the spawn recipe are worth stealing. `PHP_BINARY`, not the
 * string `"php"`, launches the child on *this* interpreter, so a parent started
 * from a static build does not hand its subprocess a different PHP off `$PATH`.
 * And {@see childEnvironment()} passes `proc_open()` an explicit allowlist, so
 * the child gets that array and nothing else: a filesystem server has no
 * business seeing your API keys, and the one thing it does need — its sandbox
 * root — arrives as a positional argument, where nothing ambient can change it.
 *
 * The `initialize` handshake inside `connect()` *is* the readiness signal.
 * There is no sleep and no port to poll.
 */
final readonly class McpFsClient implements FileReader
{
    private const string CLIENT_NAME = 'ch13-personal-agent';

    private const string CLIENT_VERSION = '0.1.0';

    /** Everything a spawned PHP needs, and nothing that could be a secret. */
    private const array BASE_ENV_VARS = ['HOME', 'LOGNAME', 'PATH', 'SHELL', 'TERM', 'USER'];

    public function __construct(private Client $client)
    {
    }

    /** Spawn the sandboxed server for `$workspace` and return a connected client. */
    public static function connect(string $workspace, ?LoggerInterface $logger = null): self
    {
        $client = self::client($logger);
        $client->connect(self::transport($workspace, self::childEnvironment(), $logger));

        return new self($client);
    }

    public static function serverScript(): string
    {
        return __DIR__ . '/fs-server.php';
    }

    /**
     * How to launch the server: this interpreter, this script, that one directory.
     *
     * @param array<string, string> $env
     */
    public static function transport(string $workspace, array $env, ?LoggerInterface $logger = null): StdioTransport
    {
        return new StdioTransport(
            command: \PHP_BINARY,
            args: [self::serverScript(), realpath($workspace) ?: $workspace],
            env: $env,
            logger: $logger,
        );
    }

    /** Announced to the server during capability negotiation. */
    public static function client(?LoggerInterface $logger = null): Client
    {
        $builder = Client::builder()->setClientInfo(self::CLIENT_NAME, self::CLIENT_VERSION);
        if ($logger !== null) {
            $builder->setLogger($logger);
        }

        return $builder->build();
    }

    /**
     * The child's whole environment: a fixed allowlist, and nothing else.
     *
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    public static function childEnvironment(array $overrides = []): array
    {
        $env = [];
        foreach (self::BASE_ENV_VARS as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }

        return [...$env, ...$overrides];
    }

    public function readTextFile(string $path): string
    {
        return self::textOf($this->client->callTool(FsCapabilities::READ_TOOL, ['path' => $path]));
    }

    public function listDirectory(string $path = FsCapabilities::CURRENT_DIRECTORY): string
    {
        return self::textOf($this->client->callTool(FsCapabilities::LIST_TOOL, ['path' => $path]));
    }

    public function writeTextFile(string $path, string $contents): string
    {
        return self::textOf($this->client->callTool(
            FsCapabilities::WRITE_TOOL,
            ['path' => $path, 'contents' => $contents],
        ));
    }

    /**
     * The tool names the server advertises — discovery, not configuration.
     *
     * @return list<string>
     */
    public function toolNames(): array
    {
        $names = [];
        foreach ($this->client->listTools()->tools as $tool) {
            $names[] = $tool->name;
        }
        sort($names);

        return $names;
    }

    /** Closes the session, which terminates the child process. */
    public function disconnect(): void
    {
        $this->client->disconnect();
    }

    /**
     * Flatten a tool result to text, turning the in-band `isError` flag back
     * into an exception on this side of the protocol.
     *
     * That conversion is what lets {@see Orchestrator} treat a refusal
     * identically whether it crossed a process boundary or came from a
     * stand-in, and it is why the refusal text — never file bytes — is what
     * ends up in the model's next turn.
     */
    private static function textOf(CallToolResult $result): string
    {
        // `TextContent::$text` is declared `mixed` — the constructor normalises
        // anything non-string into JSON — so it is narrowed here rather than
        // assumed, which is what level 9 is for.
        $parts = [];
        foreach ($result->content as $part) {
            if ($part instanceof TextContent && is_string($part->text)) {
                $parts[] = $part->text;
            }
        }
        $text = implode("\n", $parts);

        if ($result->isError) {
            throw new FsToolException($text === '' ? FsToolException::FALLBACK_MESSAGE : $text);
        }

        return $text;
    }
}
