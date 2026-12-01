<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use Mcp\Server\Capability\Registry\Container;
use Mcp\Server\Server;

/**
 * Assembles the filesystem MCP server, in one place, so `src/fs-server.php`
 * (stdio, for a real host) and the in-process tests boot the same object graph.
 *
 * `setDiscovery()` scans this directory and registers every `#[McpTool]` method
 * it finds. Discovery only *finds* the class; the pre-built instance in the
 * container is what handles calls, which is how {@see FsCapabilities} keeps its
 * {@see Sandbox} instead of being new-ed up by the framework with none. Getting
 * that wiring wrong would produce a server with no boundary at all, so the
 * container is not an optional nicety here.
 */
final class FsServerFactory
{
    public const string SERVER_NAME = 'ch13-fs';

    public const string SERVER_VERSION = '0.1.0';

    public const string INSTRUCTIONS = 'Read-only access to one directory. Paths outside it are refused.';

    public const string READY_MESSAGE = 'MCP filesystem server listening on stdio, sandboxed to ';

    public static function build(FsCapabilities $capabilities): Server
    {
        $container = new Container();
        $container->set(FsCapabilities::class, $capabilities);

        return Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::SERVER_VERSION)
            ->setInstructions(self::INSTRUCTIONS)
            ->setContainer($container)
            ->setDiscovery(__DIR__, ['.'])
            ->build();
    }

    /**
     * The production wiring: one sandbox root, diagnostics on STDERR.
     *
     * The root arrives as an argument rather than out of the environment on
     * purpose — the server is launched by a client that already decided which
     * directory it may see, and ambient configuration is exactly what you do
     * not want deciding the extent of a sandbox.
     */
    public static function sandboxedTo(string $root): Server
    {
        return self::build(new FsCapabilities(
            Sandbox::rootedAt($root),
            Diagnostics::toStderr(),
        ));
    }
}
