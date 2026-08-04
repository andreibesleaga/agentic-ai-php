<?php

declare(strict_types=1);

/**
 * Ch12 enterprise-telemetry entry point.
 *
 *   php examples/ch12-mcp-protocol/enterprise-telemetry/bin/main.php
 *   php examples/ch12-mcp-protocol/enterprise-telemetry/bin/main.php CUST-99999
 *
 * The demo *is* the client, so this is the repo-standard entry point delegating
 * to `src/client.php` — the file that mirrors the TypeScript original's
 * `src/client.ts`. Keeping one script rather than two means there is exactly one
 * spawn recipe in this example.
 *
 * Exits 0 with no API key set; to run just the server (for a real host such as
 * Claude Desktop) launch `src/server.php` instead.
 */

require __DIR__ . '/../src/client.php';
