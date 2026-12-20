<?php

declare(strict_types=1);

/**
 * Vendor agent — the `php -S` router. Port of the `createServer()` callback in
 * `src/vendor.ts`.
 *
 *   php -S 127.0.0.1:8080 -d output_buffering=0 bin/vendor.php
 *
 * `-d output_buffering=0` is not optional: with a buffer in front of it, PHP
 * holds every SSE frame until the response ends, and `message/stream` silently
 * stops being a stream.
 *
 * This file owns only what A2A leaves to the transport — routing, the bearer
 * gate, and the public Agent Card route. Everything below the wire is
 * {@see \AgenticAi\Ch11\ConciergeVendor\VendorApp} and the SDK.
 */

require __DIR__ . '/bootstrap.php';

use AgenticAi\Ch11\ConciergeVendor\BearerAuth;
use AgenticAi\Ch11\ConciergeVendor\Llm;
use AgenticAi\Ch11\ConciergeVendor\VendorApp;

// Warnings must never reach the response body: anything printed before the
// JSON-RPC payload corrupts the protocol stream for a strict client.
ini_set('display_errors', '0');

if (PHP_SAPI === 'cli') {
    fwrite(STDERR, "This file is a router for PHP's built-in server, not a CLI script.\n");
    fwrite(STDERR, "  php -S 127.0.0.1:8080 -d output_buffering=0 " . __FILE__ . "\n");
    fwrite(STDERR, "Or run the full offline demo:  php bin/main.php\n");
    exit(1);
}

$requestMethod = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$requestUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '127.0.0.1';

$app = VendorApp::create('http://' . $host, Llm::fromEnvironment());

/** @param array<string, mixed> $body */
$sendJson = static function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
};

// 1. Public Agent Card discovery — no auth (§11.7).
if ($requestMethod === 'GET' && $path === '/.well-known/agent-card.json') {
    $sendJson(200, $app->agentCard());

    return;
}

// 2. JSON-RPC entry point — bearer-gated.
if ($requestMethod !== 'POST' || $path !== '/a2a') {
    http_response_code(404);

    return;
}

$authorization = is_string($_SERVER['HTTP_AUTHORIZATION'] ?? null) ? $_SERVER['HTTP_AUTHORIZATION'] : null;
if (!BearerAuth::fromEnvironment()->authorize($authorization)) {
    $sendJson(401, ['error' => 'unauthorized']);

    return;
}

// Body cap, 1 MiB as in the compliance proxy: the declared length is checked
// first, and the read itself stops one byte past the cap.
$maxBodyBytes = 1_048_576;
$declaredLength = is_string($_SERVER['CONTENT_LENGTH'] ?? null) ? $_SERVER['CONTENT_LENGTH'] : '';
$tooLarge = ctype_digit($declaredLength) && (int) $declaredLength > $maxBodyBytes;
$body = $tooLarge ? '' : (string) file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
if ($tooLarge || strlen($body) > $maxBodyBytes) {
    $sendJson(413, ['error' => 'payload too large']);

    return;
}

$rpc = json_decode($body, true);
if (!is_array($rpc)) {
    $sendJson(400, ['error' => 'invalid json']);

    return;
}

/** @var array<string, mixed> $rpc */

// 3. message/stream writes its own `text/event-stream` headers and frames
//    through the SDK's SSEStreamer, so nothing may be echoed around it.
if (($rpc['method'] ?? null) === 'message/stream') {
    $app->handle($rpc);

    return;
}

$sendJson(200, $app->handle($rpc));
