<?php

declare(strict_types=1);

/**
 * MCP server for Ch12 §12.9 — exposes a single tool, `fetch_customer_telemetry`.
 *
 * A host (Claude Desktop, Cursor, the demo client next door) normally launches
 * this for you; run it by hand to see the handshake:
 *
 *   php examples/ch12-mcp-protocol/enterprise-telemetry/src/server.php
 *
 * Nothing here writes to STDOUT: that stream belongs to newline-framed JSON-RPC
 * for as long as the transport lives.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryServerFactory;
use Mcp\Server\Transport\StdioTransport;

fwrite(\STDERR, TelemetryServerFactory::READY_MESSAGE . "\n");

// Stdio for local hosts; swap in StreamableHttpTransport for a remote one.
TelemetryServerFactory::fromEnvironment()->run(new StdioTransport());
