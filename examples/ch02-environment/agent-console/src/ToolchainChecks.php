<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The checks that describe the *machine*: is the interpreter new enough, is
 * Composer installed, are the extensions this repository's examples need
 * compiled in.
 *
 * These are the PHP equivalents of what the TypeScript workstation asks in
 * `scripts/check-prereqs.sh` (Node major version, `pnpm --version`,
 * `docker info`). They are separated from {@see EnvironmentChecker}, which asks
 * about *this repository's configuration* instead — two different questions,
 * two different reasons to change, and it keeps each class small enough to read
 * in one pass.
 *
 * Both collaborators are injected, so a test can describe a PHP 8.1 box with no
 * `curl` and no Composer without owning one.
 */
final readonly class ToolchainChecks
{
    /** Matches the repository's `composer.json` requirement (`"php": ">=8.3"`). */
    public const string PHP_FLOOR = '8.3';

    /** What the examples in this repository actually use; PHP's other defaults are assumed. */
    public const array REQUIRED_EXTENSIONS = ['json', 'mbstring', 'curl'];

    public function __construct(
        private Runtime $runtime,
        private BinaryLocator $locator,
    ) {
    }

    /** @return list<CheckResult> in the order they should be printed */
    public function all(): array
    {
        return [$this->phpVersion(), $this->composer(), $this->extensions()];
    }

    private function phpVersion(): CheckResult
    {
        if (!$this->runtime->isAtLeast(self::PHP_FLOOR)) {
            $detail = sprintf('%s (need >= %s)', $this->runtime->version, self::PHP_FLOOR);

            return new CheckResult('php-version', Status::TooOld, $detail);
        }

        return new CheckResult('php-version', Status::Ok, $this->runtime->version);
    }

    private function composer(): CheckResult
    {
        $path = $this->locator->locate('composer');
        if ($path === null) {
            return new CheckResult('composer', Status::Missing, 'install: https://getcomposer.org/download/');
        }

        return new CheckResult('composer', Status::Ok, $path);
    }

    private function extensions(): CheckResult
    {
        $missing = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            fn (string $name): bool => !$this->runtime->hasExtension($name),
        ));
        if ($missing !== []) {
            return new CheckResult('php-extensions', Status::Missing, 'missing: ' . implode(', ', $missing));
        }

        return new CheckResult('php-extensions', Status::Ok, implode(', ', self::REQUIRED_EXTENSIONS));
    }
}
