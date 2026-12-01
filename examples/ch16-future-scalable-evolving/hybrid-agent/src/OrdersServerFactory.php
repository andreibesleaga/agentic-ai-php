<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use Mcp\Server\Capability\Registry\Container;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Session\SessionStoreInterface;

/**
 * Assembles the MCP server, so `src/server.php` and the tests boot the same
 * object graph.
 *
 * `setDiscovery()` scans this directory and registers every `#[McpTool]` method
 * it finds — the attribute-based route the official SDK documents. Discovery
 * only *finds* {@see OrdersCapabilities}; the pre-built instance in the
 * container is what actually handles calls, which is how the capability keeps
 * its constructor dependency instead of being new-ed up with none.
 *
 * A fresh `Server` is built for **every HTTP request** (see `src/server.php`).
 * That is the deliberate design of the TypeScript original, which builds a new
 * `McpServer` per request in the SDK's stateless style so independent clients
 * can share one URL. The session *store*, though, must outlive the request: the
 * MCP Streamable-HTTP spec requires a session id on every non-`initialize`
 * request, so the store is file-backed. See the README's "Simplifications vs the
 * TypeScript version".
 */
final class OrdersServerFactory
{
    public const string SERVER_NAME = 'edge-data';

    public const string SERVER_VERSION = '1.0.0';

    public const string DB_DIR_ENV_VAR = 'MCP_DB_DIR';

    public const string SESSION_DIR_ENV_VAR = 'MCP_SESSION_DIR';

    private const string SESSION_DIR_PREFIX = 'hybrid-agent-mcp-sessions';

    public static function build(OrdersCapabilities $capabilities, SessionStoreInterface $sessions): Server
    {
        $container = new Container();
        $container->set(OrdersCapabilities::class, $capabilities);

        return Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::SERVER_VERSION)
            ->setContainer($container)
            ->setDiscovery(__DIR__, ['.'])
            ->setSession($sessions)
            ->build();
    }

    /**
     * The production wiring: seed the database if it is empty, then serve.
     *
     * Seeding on every request rather than once at process start is what a front
     * controller costs you — but it is a single `COUNT(*)` once the table has
     * rows, and it removes the "did you remember to run the seeder" step that
     * the TypeScript version needs a separate script for.
     *
     * @param array<string, string> $env
     */
    public static function fromEnvironment(array $env): Server
    {
        $pdo = OrdersSeeder::connect(self::databaseDirectory($env));
        (new OrdersSeeder($pdo))->seedIfEmpty();

        return self::build(
            new OrdersCapabilities(new OrdersRepository($pdo)),
            new FileSessionStore(self::sessionDirectory($env)),
        );
    }

    /** @param array<string, string> $env */
    public static function databaseDirectory(array $env): string
    {
        $configured = $env[self::DB_DIR_ENV_VAR] ?? '';

        return $configured !== '' ? $configured : dirname(__DIR__) . '/data';
    }

    /** @param array<string, string> $env */
    private static function sessionDirectory(array $env): string
    {
        $configured = $env[self::SESSION_DIR_ENV_VAR] ?? '';

        return $configured !== '' ? $configured : sys_get_temp_dir() . '/' . self::SESSION_DIR_PREFIX;
    }
}
