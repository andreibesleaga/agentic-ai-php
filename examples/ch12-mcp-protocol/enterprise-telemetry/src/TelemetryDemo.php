<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

use Mcp\Client\Client;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Psr\Log\LoggerInterface;

/**
 * The demo MCP client: spawns the server over stdio, lists its tools, calls
 * one, prints what came back — proving the server works end to end without
 * Claude Desktop, Cursor or any other host.
 *
 * The spawn recipe is the reusable part. `PHP_BINARY` (not the string `"php"`)
 * launches the child on *this* interpreter, so a parent started from a static
 * build does not hand its server subprocess a different PHP off `$PATH`.
 *
 * {@see childEnvironment()} is the other half: `proc_open()` with an explicit
 * environment array gives the child that array and nothing else, so the offline
 * test run is airtight — if a key is not in the allowlist the server cannot see
 * it, whatever sits in your shell.
 */
final class TelemetryDemo
{
    public const string DEFAULT_CUSTOMER_ID = 'CUST-12345';

    private const string CLIENT_NAME = 'telemetry-demo-client';

    private const string CLIENT_VERSION = '0.1.0';

    /** Everything a spawned PHP needs, and nothing that could be a secret. */
    private const array BASE_ENV_VARS = ['HOME', 'LOGNAME', 'PATH', 'SHELL', 'TERM', 'USER'];

    /** This example's own variables, forwarded to the server when they are set. */
    private const array FORWARDED_ENV_VARS = [
        SummarizerFactory::API_KEY_ENV_VAR,
        SummarizerFactory::MODEL_ENV_VAR,
        EnvClock::FAKE_NOW_ENV_VAR,
    ];

    /** @var resource */
    private $output;

    /** @param resource $output */
    public function __construct(private readonly Client $client, $output)
    {
        $this->output = $output;
    }

    public static function serverScript(): string
    {
        return __DIR__ . '/server.php';
    }

    /**
     * How to launch the server: this interpreter, running `src/server.php`.
     *
     * @param array<string, string> $env
     */
    public static function transport(array $env, ?LoggerInterface $logger = null): StdioTransport
    {
        return new StdioTransport(
            command: \PHP_BINARY,
            args: [self::serverScript()],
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
     * The child's whole environment: a fixed allowlist, plus this example's own
     * variables when the parent has them, plus anything a caller pins explicitly.
     *
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    public static function childEnvironment(array $overrides = []): array
    {
        $env = [];
        foreach ([...self::BASE_ENV_VARS, ...self::FORWARDED_ENV_VARS] as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }

        return [...$env, ...$overrides];
    }

    public function run(string $customerId): void
    {
        $this->printTools();

        $this->write(
            "\nCalling fetch_customer_telemetry({ customerId: \"{$customerId}\", includeBilling: true })…\n",
        );
        $result = $this->client->callTool(
            TelemetryCapabilities::TOOL_NAME,
            ['customerId' => $customerId, 'includeBilling' => true],
        );

        $this->printResult($result);
    }

    private function printTools(): void
    {
        $this->write("\nDiscovered tools:\n");
        foreach ($this->client->listTools()->tools as $tool) {
            $this->write("  • {$tool->name} — " . ($tool->description ?? '(no description)') . "\n");
            $schema = json_encode($tool->inputSchema, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
            $this->write("    inputSchema: {$schema}\n");
        }
    }

    private function printResult(CallToolResult $result): void
    {
        $this->write("\nisError: " . ($result->isError ? 'true' : 'false') . "\n");
        foreach ($result->content as $part) {
            if ($part instanceof TextContent && is_string($part->text)) {
                $this->write("---\n{$part->text}\n");
            }
        }
    }

    private function write(string $text): void
    {
        fwrite($this->output, $text);
    }
}
