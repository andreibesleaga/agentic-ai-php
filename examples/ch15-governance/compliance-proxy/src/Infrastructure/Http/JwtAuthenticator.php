<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;

/**
 * Verifies the agent's bearer token and turns it into a {@see JwtClaims}.
 *
 * Ephemeral identity is the first guard for a reason: everything downstream —
 * the rate-limit key, the role the policy engine looks up, the `agentId` in the
 * audit record — is derived from a *verified* signature, never from a header the
 * caller could set.
 *
 * `HS256` is pinned explicitly. Accepting whatever algorithm the token's own
 * header names is the classic JWT vulnerability, and `firebase/php-jwt`'s
 * `Key` object is what makes pinning the default here.
 */
final readonly class JwtAuthenticator
{
    public const string ALGORITHM = 'HS256';

    private const string BEARER_PREFIX = 'bearer ';

    public function __construct(private string $secret)
    {
    }

    /** @return JwtClaims|null null means 401 — no token, bad signature, or expired */
    public function authenticate(string $authorizationHeader): ?JwtClaims
    {
        if (!str_starts_with(strtolower($authorizationHeader), self::BEARER_PREFIX)) {
            return null;
        }

        $token = trim(substr($authorizationHeader, strlen(self::BEARER_PREFIX)));

        try {
            $payload = JWT::decode($token, new Key($this->secret, self::ALGORITHM));

            return self::toClaims(ArrayReader::from((array) $payload));
        } catch (UnexpectedValueException | MalformedDataException | \DomainException) {
            // Every rejection is the same answer to the caller. Distinguishing
            // "expired" from "forged" here would hand an attacker an oracle.
            return null;
        }
    }

    private static function toClaims(ArrayReader $payload): JwtClaims
    {
        return new JwtClaims(
            $payload->string('sub'),
            $payload->stringList('roles'),
            $payload->nullableString('dataBoundary'),
        );
    }
}
