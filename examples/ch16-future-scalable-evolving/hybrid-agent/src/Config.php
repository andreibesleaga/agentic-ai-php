<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7 — runtime configuration, resolved once and then immutable.
 *
 * The environment is read in exactly one place: {@see self::fromEnvironment()},
 * called from `bin/main.php`. Nothing below this class reads `getenv()` —
 * everything is passed down. That is what makes the whole example testable
 * without touching global state.
 */
final readonly class Config
{
    /**
     * The MCP server is a `php -S` front controller, so the endpoint carries the
     * `/mcp` path where the TypeScript default (a bare Node HTTP server on
     * `http://localhost:8080`) did not.
     */
    public const string DEFAULT_MCP_ENDPOINT = 'http://127.0.0.1:8080/mcp';

    public const string DEFAULT_REFLECTIONS_PATH = './reflections.jsonl';

    public function __construct(
        public PlannerSettings $planner,
        public string $mcpEndpoint,
        public string $reflectionsPath,
        public RunLimits $limits,
    ) {
    }

    /**
     * Build a config from an environment map (pass `getenv()` at the edge).
     *
     * @param array<string, string> $env
     */
    public static function fromEnvironment(array $env): self
    {
        return new self(
            new PlannerSettings(
                self::text($env, 'OPENROUTER_API_KEY'),
                self::text($env, 'OPENROUTER_MODEL') ?? OpenRouterPlanner::DEFAULT_MODEL,
                self::baseUrl($env),
            ),
            self::text($env, 'MCP_ENDPOINT') ?? self::DEFAULT_MCP_ENDPOINT,
            self::text($env, 'REFLECTIONS_PATH') ?? self::DEFAULT_REFLECTIONS_PATH,
            new RunLimits(
                self::positiveInt($env, 'TOKEN_BUDGET', RunLimits::DEFAULT_TOKEN_BUDGET),
                self::positiveInt($env, 'MAX_ITER', RunLimits::DEFAULT_MAX_ITER),
            ),
        );
    }

    /** @param array<string, string> $env */
    private static function baseUrl(array $env): string
    {
        $url = self::text($env, 'OPENROUTER_BASE_URL');
        if ($url === null) {
            return OpenRouterPlanner::OPENROUTER_BASE_URL;
        }
        $parts = parse_url($url);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if ($scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))) {
            return $url;
        }

        throw new \InvalidArgumentException('OPENROUTER_BASE_URL must use https, or http to localhost only');
    }

    /** @param array<string, string> $env */
    private static function text(array $env, string $name): ?string
    {
        $value = $env[$name] ?? '';

        return $value === '' ? null : $value;
    }

    /**
     * The TypeScript's `Math.max(1, parseInt(x, 10) || default)` clamp: an
     * unset, unparseable or zero value falls back to the default, and the
     * result is never below 1.
     *
     * @param array<string, string> $env
     */
    private static function positiveInt(array $env, string $name, int $default): int
    {
        $raw = self::text($env, $name);
        $parsed = $raw === null ? $default : (int) $raw;

        return max(1, $parsed === 0 ? $default : $parsed);
    }
}
