<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The manuscript §13.10.5 `runConfig`: three optional overrides, `null`
 * meaning "use the default". The defaults are the TypeScript original's
 * numbers, preserved exactly.
 */
final readonly class BudgetOptions
{
    public const int DEFAULT_MAX_TOKENS = 50_000;

    public const int DEFAULT_MAX_ITERATIONS = 6;

    public const int DEFAULT_MAX_WALL_CLOCK_MS = 30_000;

    public const string MAX_TOKENS_VAR = 'BUDGET_MAX_TOKENS';

    public const string MAX_ITERATIONS_VAR = 'BUDGET_MAX_ITERATIONS';

    public const string MAX_WALL_CLOCK_MS_VAR = 'BUDGET_MAX_WALLCLOCK_MS';

    public function __construct(
        public ?int $maxTokens = null,
        public ?int $maxIterations = null,
        public ?int $maxWallClockMs = null,
    ) {
    }

    /**
     * Read the three overrides at the edge — `bin/main.php` calls this once.
     *
     * A value that is not a positive integer is ignored rather than rejected,
     * which is the TypeScript original's behaviour: a typo in a budget variable
     * must not stop the agent from starting, it must fall back to the default.
     *
     * @param array<string, string> $env
     */
    public static function fromEnvironment(array $env): self
    {
        return new self(
            maxTokens: self::positiveInt($env[self::MAX_TOKENS_VAR] ?? null),
            maxIterations: self::positiveInt($env[self::MAX_ITERATIONS_VAR] ?? null),
            maxWallClockMs: self::positiveInt($env[self::MAX_WALL_CLOCK_MS_VAR] ?? null),
        );
    }

    public function tokens(): int
    {
        return $this->maxTokens ?? self::DEFAULT_MAX_TOKENS;
    }

    public function iterations(): int
    {
        return $this->maxIterations ?? self::DEFAULT_MAX_ITERATIONS;
    }

    public function wallClockMs(): int
    {
        return $this->maxWallClockMs ?? self::DEFAULT_MAX_WALL_CLOCK_MS;
    }

    private static function positiveInt(?string $raw): ?int
    {
        if ($raw === null || !ctype_digit($raw)) {
            return null;
        }
        $value = (int) $raw;

        return $value > 0 ? $value : null;
    }
}
