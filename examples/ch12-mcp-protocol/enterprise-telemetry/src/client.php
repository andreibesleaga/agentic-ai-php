<?php

declare(strict_types=1);

/**
 * Tiny demo MCP client — the PHP counterpart of the TypeScript original's
 * `src/client.ts`.
 *
 *   php examples/ch12-mcp-protocol/enterprise-telemetry/src/client.php
 *   php examples/ch12-mcp-protocol/enterprise-telemetry/src/client.php CUST-99999
 *
 * It spawns `src/server.php` over stdio, negotiates capabilities, lists the
 * tools the server advertises and calls one. With no `OPENROUTER_API_KEY` set
 * the summary comes from the deterministic template, so this always runs
 * offline and always exits 0.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryDemo;

$customerId = $argv[1] ?? TelemetryDemo::DEFAULT_CUSTOMER_ID;

$client = TelemetryDemo::client();
$client->connect(TelemetryDemo::transport(TelemetryDemo::childEnvironment()));

try {
    (new TelemetryDemo($client, \STDOUT))->run($customerId);
} finally {
    // Closing the transport terminates the child process — on the error path too.
    $client->disconnect();
}
