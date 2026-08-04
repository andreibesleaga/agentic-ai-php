<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidConfigurationException;

/**
 * Builds a {@see Config} from an environment mapping. The mapping is a
 * *parameter*, not `getenv()`, so tests hand it a plain array.
 *
 * Two rules the TypeScript original does not have:
 *
 * - **An empty value means unset.** `.env.example` ships every key with an
 *   empty value, so `POLICY_FILE=` must fall back to the default rather than
 *   resolve to the current directory.
 * - **`AGENT_TLS_TERMINATED=false` means false.** The TypeScript config uses
 *   `z.coerce.boolean()`, which follows JavaScript truthiness and therefore
 *   reads the *string* `"false"` as `true`. For a security-posture flag that is
 *   a footgun, not a behaviour to reproduce; the Python port fixed it the same
 *   way and the README records the divergence.
 */
final class ConfigLoader
{
    public const int DEFAULT_PORT = 8080;
    public const string DEFAULT_UPSTREAM_URL = 'https://api.openai.com';
    public const string DEFAULT_POLICY_FILE = './policies.yml';
    public const string DEFAULT_AUDIT_LOG_FILE = './audit.jsonl';
    public const int DEFAULT_CIRCUIT_BREAKER_THRESHOLD = 10;
    public const int DEFAULT_CIRCUIT_BREAKER_WINDOW_MS = 60_000;
    public const int DEFAULT_RATE_LIMIT_MAX = 60;
    public const int DEFAULT_RATE_LIMIT_WINDOW_MS = 60_000;

    /** Accepted spellings of "yes". Anything else — including `false` — is no. */
    private const array TRUE_VALUES = ['1', 'true', 'yes', 'on'];

    /** @param array<string, string|null> $env */
    public static function fromEnvironment(array $env): Config
    {
        return new Config(
            new UpstreamConfig(
                self::text($env, 'UPSTREAM_URL', self::DEFAULT_UPSTREAM_URL),
                self::required($env, 'UPSTREAM_API_KEY'),
            ),
            new RuntimeConfig(
                self::number($env, 'PORT', self::DEFAULT_PORT, 1),
                self::text($env, 'POLICY_FILE', self::DEFAULT_POLICY_FILE),
                self::text($env, 'AUDIT_LOG_FILE', self::DEFAULT_AUDIT_LOG_FILE),
            ),
            new SecurityPosture(
                self::required($env, 'JWT_SECRET'),
                new TlsSettings(
                    self::flag($env, 'AGENT_TLS_TERMINATED'),
                    self::optional($env, 'TLS_KEY_FILE'),
                    self::optional($env, 'TLS_CERT_FILE'),
                ),
                self::flag($env, 'AUDIT_LOG_ENCRYPTED_AT_REST'),
            ),
            self::limits($env),
        );
    }

    /** @param array<string, string|null> $env */
    private static function limits(array $env): GuardLimits
    {
        return new GuardLimits(
            self::number($env, 'CIRCUIT_BREAKER_THRESHOLD', self::DEFAULT_CIRCUIT_BREAKER_THRESHOLD, 1),
            self::number($env, 'CIRCUIT_BREAKER_WINDOW_MS', self::DEFAULT_CIRCUIT_BREAKER_WINDOW_MS, 1000),
            self::number($env, 'RATE_LIMIT_MAX', self::DEFAULT_RATE_LIMIT_MAX, 1),
            self::number($env, 'RATE_LIMIT_WINDOW_MS', self::DEFAULT_RATE_LIMIT_WINDOW_MS, 1000),
        );
    }

    /** @param array<string, string|null> $env */
    private static function optional(array $env, string $name): ?string
    {
        $value = trim($env[$name] ?? '');

        return $value === '' ? null : $value;
    }

    /** @param array<string, string|null> $env */
    private static function text(array $env, string $name, string $default): string
    {
        return self::optional($env, $name) ?? $default;
    }

    /** @param array<string, string|null> $env */
    private static function required(array $env, string $name): string
    {
        return self::optional($env, $name)
            ?? throw new InvalidConfigurationException("{$name} is required");
    }

    /** @param array<string, string|null> $env */
    private static function flag(array $env, string $name): bool
    {
        $value = self::optional($env, $name);

        return $value !== null && in_array(strtolower($value), self::TRUE_VALUES, true);
    }

    /** @param array<string, string|null> $env */
    private static function number(array $env, string $name, int $default, int $minimum): int
    {
        $value = self::optional($env, $name);
        if ($value === null) {
            return $default;
        }
        if (preg_match('/^-?\d+$/', $value) !== 1) {
            throw new InvalidConfigurationException("{$name} must be an integer, got \"{$value}\"");
        }

        $parsed = (int) $value;
        if ($parsed < $minimum) {
            throw new InvalidConfigurationException("{$name} must be at least {$minimum}, got {$parsed}");
        }

        return $parsed;
    }
}
