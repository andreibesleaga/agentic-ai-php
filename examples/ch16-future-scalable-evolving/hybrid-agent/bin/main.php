<?php

declare(strict_types=1);

/**
 * Ch16 hybrid-agent entry point — the port of the TypeScript `src/index.ts`.
 *
 *   php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php
 *   php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php "list orders for ..."
 *
 * Exits 0 with no API key set: the planner falls back to a deterministic plan
 * and the run completes. The MCP server does not have to be running either — an
 * unreachable endpoint becomes an `{"error": …}` entry in the trace rather than
 * a crash. Start it in another shell to see real rows:
 *
 *   php -S 127.0.0.1:8080 -d output_buffering=0 \
 *       examples/ch16-future-scalable-evolving/hybrid-agent/src/server.php
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch16\HybridAgent\Config;
use AgenticAi\Ch16\HybridAgent\HybridAgentCli;

/** @var array<string, string> $environment */
$environment = getenv();

$cli = new HybridAgentCli(Config::fromEnvironment($environment), \STDOUT);

exit($cli->run(HybridAgentCli::goalFrom(array_slice($argv, 1))));
