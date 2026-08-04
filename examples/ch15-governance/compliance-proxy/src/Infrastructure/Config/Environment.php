<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

use Dotenv\Dotenv;

/**
 * Reads the process environment, optionally overlaid with a local `.env`.
 *
 * Called from the composition root and nowhere else. Everything downstream
 * receives a {@see Config}; `getenv()` never appears below this line, which is
 * what lets every layer be constructed in a test with a plain array.
 */
final class Environment
{
    /** Keys this example understands. Anything else in the environment is ignored. */
    public const array KEYS = [
        'PORT',
        'UPSTREAM_URL',
        'UPSTREAM_API_KEY',
        'JWT_SECRET',
        'POLICY_FILE',
        'AUDIT_LOG_FILE',
        'AGENT_TLS_TERMINATED',
        'AUDIT_LOG_ENCRYPTED_AT_REST',
        'TLS_KEY_FILE',
        'TLS_CERT_FILE',
        'CIRCUIT_BREAKER_THRESHOLD',
        'CIRCUIT_BREAKER_WINDOW_MS',
        'RATE_LIMIT_MAX',
        'RATE_LIMIT_WINDOW_MS',
    ];

    /**
     * @return array<string, string|null>
     */
    public static function read(?string $dotEnvDirectory = null): array
    {
        if ($dotEnvDirectory !== null && is_file($dotEnvDirectory . '/.env')) {
            Dotenv::createImmutable($dotEnvDirectory)->safeLoad();
        }

        $env = [];
        foreach (self::KEYS as $key) {
            $env[$key] = self::lookup($key);
        }

        return $env;
    }

    private static function lookup(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($value) ? $value : null;
    }
}
