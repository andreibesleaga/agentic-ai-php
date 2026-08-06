<?php

declare(strict_types=1);

/**
 * The filesystem MCP server for Ch13 §13.10 — three tools, one directory.
 *
 * `McpFsClient` launches this for you; run it by hand to watch the handshake:
 *
 *   php examples/ch13-advanced-agentic/personal-agent/src/fs-server.php ./agent-home
 *
 * The workspace root is a positional argument, exactly as the npm reference
 * server took it in the TypeScript original: no ambient configuration decides
 * how far the sandbox reaches.
 *
 * Nothing here writes to STDOUT — that stream belongs to newline-framed
 * JSON-RPC for as long as the transport lives.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch13\PersonalAgent\FsServerFactory;
use Mcp\Server\Transport\StdioTransport;

$root = $argv[1] ?? null;
if (!is_string($root) || $root === '') {
    fwrite(\STDERR, "usage: php fs-server.php <workspace-root>\n");

    exit(2);
}

// Logged before run(): the transport blocks and offers no post-connect hook.
fwrite(\STDERR, FsServerFactory::READY_MESSAGE . $root . "\n");

FsServerFactory::sandboxedTo($root)->run(new StdioTransport());
