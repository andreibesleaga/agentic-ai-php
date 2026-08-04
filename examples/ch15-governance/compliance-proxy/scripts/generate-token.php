<?php

declare(strict_types=1);

/**
 * Mint a test agent JWT. Port of `scripts/generate-token.ts`.
 *
 *   php examples/ch15-governance/compliance-proxy/scripts/generate-token.php
 *
 * Ephemeral identity in one file: the token carries the agent id, its roles and
 * its budget, and expires in an hour. The proxy trusts the signature, then asks
 * `policies.yml` what that role may actually do — the claims are an identity,
 * not a permission grant.
 *
 * Claim names stay camelCase so a token minted here is accepted by the
 * TypeScript and Python proxies too.
 */

require __DIR__ . '/../bin/bootstrap.php';

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\JwtAuthenticator;
use Firebase\JWT\JWT;

const DEFAULT_SECRET = 'dev-secret-change-me-in-production';
const TOKEN_LIFETIME_SECONDS = 3600;

$env = compliance_proxy_environment();
$secret = ($env['JWT_SECRET'] ?? '') !== '' ? (string) $env['JWT_SECRET'] : DEFAULT_SECRET;

$issuedAt = time();
$payload = [
    'sub' => 'agent-001',
    'roles' => ['researcher'],
    'allowedModels' => ['gpt-4o', 'gpt-4o-mini'],
    'maxTokens' => 4096,
    'dataBoundary' => 'eu',
    'iat' => $issuedAt,
    'exp' => $issuedAt + TOKEN_LIFETIME_SECONDS,
];

$token = JWT::encode($payload, $secret, JwtAuthenticator::ALGORITHM);

echo "JWT Token (valid 1 hour):\n";
echo $token . "\n";
echo "\nPayload:\n";
echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
echo "\nUsage:\n";
echo "curl -X POST http://localhost:8080/v1/chat/completions \\\n";
echo "  -H \"Authorization: Bearer {$token}\" \\\n";
echo "  -H \"Content-Type: application/json\" \\\n";
echo "  -d '{\"model\":\"gpt-4o\",\"messages\":[{\"role\":\"user\",\"content\":\"Hello\"}]}'\n";

exit(0);
