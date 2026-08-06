<?php

declare(strict_types=1);

/**
 * Ch16 §16.7.7 — the MCP server front controller.
 *
 * Run it with PHP's built-in web server:
 *
 *   php -S 127.0.0.1:8080 -d output_buffering=0 \
 *       examples/ch16-future-scalable-evolving/hybrid-agent/src/server.php
 *
 * `php -S <addr> <file>` routes **every** request to this script, so the client's
 * `/mcp` endpoint lands here without a router. `-d output_buffering=0` matters
 * the moment a response becomes an SSE stream: with a buffer in front of it, PHP
 * holds the frames until the response ends and the stream stops being a stream.
 *
 * The whole file is the request→response function that a front controller is:
 * build the server, hand the transport this request, emit what comes back. A
 * fresh `Server` per request is the TypeScript original's design, not an
 * accident of the SAPI — see {@see OrdersServerFactory}.
 *
 * Diagnostics go to STDERR. Under `php -S` STDOUT would be the response body.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch16\HybridAgent\OrdersServerFactory;
use Mcp\Server\Transport\StreamableHttpTransport;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\ResponseEmitter;

/** @var array<string, string> $environment */
$environment = getenv();

$response = OrdersServerFactory::fromEnvironment($environment)
    ->run(new StreamableHttpTransport(ServerRequestFactory::createFromGlobals()));

(new ResponseEmitter())->emit($response);
