<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Unit;

use AgenticAi\Ch02\AgentConsole\CheckResult;
use AgenticAi\Ch02\AgentConsole\Runtime;
use AgenticAi\Ch02\AgentConsole\Status;
use AgenticAi\Ch02\AgentConsole\ToolchainChecks;
use AgenticAi\Tests\Ch02\AgentConsole\Support\FakeBinaryLocator;
use PHPUnit\Framework\TestCase;

// The repo-root autoloader maps test *classes* by file, not by PSR-4, so shared
// test doubles are required explicitly — same convention as ch04's `TempDir`.
require_once __DIR__ . '/../Support/FakeBinaryLocator.php';

/**
 * The machine-facing checks: the PHP equivalents of the TypeScript workstation's
 * `scripts/check-prereqs.sh` (Node major version, `pnpm --version`,
 * `docker info`).
 *
 * Nothing here reads the real interpreter or the real `PATH`, so these
 * assertions are identical on every developer's laptop and in CI.
 */
final class ToolchainChecksTest extends TestCase
{
    private const string CURRENT_PHP = '8.3.29';

    /** @param array<string,string> $binaries */
    private function check(
        string $name,
        string $phpVersion = self::CURRENT_PHP,
        ?array $extensions = null,
        array $binaries = [],
    ): CheckResult {
        $checks = new ToolchainChecks(
            new Runtime($phpVersion, $extensions ?? ToolchainChecks::REQUIRED_EXTENSIONS),
            new FakeBinaryLocator($binaries),
        );

        foreach ($checks->all() as $check) {
            if ($check->name === $name) {
                return $check;
            }
        }

        self::fail("no '{$name}' check was produced");
    }

    public function testItReportsAnInterpreterBelowTheFloorAsTooOld(): void
    {
        $check = $this->check('php-version', phpVersion: '8.1.2');

        self::assertSame(Status::TooOld, $check->status);
        self::assertStringContainsString('8.1.2', $check->detail);
        self::assertStringContainsString('need >= 8.3', $check->detail);
    }

    public function testItReportsAnInterpreterExactlyAtTheFloorAsOk(): void
    {
        self::assertSame(Status::Ok, $this->check('php-version', phpVersion: ToolchainChecks::PHP_FLOOR)->status);
    }

    public function testItReportsAModernInterpreterWithItsFullVersion(): void
    {
        $check = $this->check('php-version');

        self::assertSame(Status::Ok, $check->status);
        self::assertSame(self::CURRENT_PHP, $check->detail);
    }

    public function testItReportsComposerAsMissingWhenItIsNotOnPath(): void
    {
        $check = $this->check('composer');

        self::assertSame(Status::Missing, $check->status);
        self::assertStringContainsString('getcomposer.org', $check->detail);
    }

    public function testItReportsComposerWithItsResolvedPath(): void
    {
        $check = $this->check('composer', binaries: ['composer' => '/usr/local/bin/composer']);

        self::assertSame(Status::Ok, $check->status);
        self::assertSame('/usr/local/bin/composer', $check->detail);
    }

    public function testItNamesExactlyTheExtensionsThatAreMissing(): void
    {
        $check = $this->check('php-extensions', extensions: ['json']);

        self::assertSame(Status::Missing, $check->status);
        self::assertSame('missing: mbstring, curl', $check->detail);
    }

    public function testItReportsAllRequiredExtensionsPresent(): void
    {
        $check = $this->check('php-extensions');

        self::assertSame(Status::Ok, $check->status);
        self::assertSame('json, mbstring, curl', $check->detail);
    }
}
