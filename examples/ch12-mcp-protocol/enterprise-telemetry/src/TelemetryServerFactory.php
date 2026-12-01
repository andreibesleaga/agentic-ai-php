<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

use Mcp\Server\Capability\Registry\Container;
use Mcp\Server\Server;

/**
 * Assembles the MCP server. One place, so `src/server.php` (stdio, for a real
 * host) and the in-process tests boot exactly the same object graph.
 *
 * `setDiscovery()` scans this directory and registers every `#[McpTool]` method
 * it finds — the attribute-based route the official SDK documents. Discovery
 * only *finds* the class; the pre-built instance in the container is what
 * actually handles calls, which is how the capability keeps its constructor
 * dependencies instead of being new-ed up by the framework with none.
 */
final class TelemetryServerFactory
{
    public const string SERVER_NAME = 'enterprise-telemetry-server';

    public const string SERVER_VERSION = '1.0.0';

    public const string INSTRUCTIONS = 'Always validate the customerId before invoking downstream tools.';

    public const string READY_MESSAGE = 'MCP telemetry server connected over stdio.';

    public static function build(TelemetryCapabilities $capabilities): Server
    {
        $container = new Container();
        $container->set(TelemetryCapabilities::class, $capabilities);

        return Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::SERVER_VERSION)
            ->setInstructions(self::INSTRUCTIONS)
            ->setContainer($container)
            ->setDiscovery(__DIR__, ['.'])
            ->build();
    }

    /** The production wiring: env-driven clock and summariser, diagnostics on STDERR. */
    public static function fromEnvironment(): Server
    {
        return self::build(new TelemetryCapabilities(
            new TelemetryBackend(new EnvClock()),
            SummarizerFactory::fromEnvironment(),
            Diagnostics::toStderr(),
        ));
    }
}
