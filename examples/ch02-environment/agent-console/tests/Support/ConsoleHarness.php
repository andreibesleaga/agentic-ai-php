<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Support;

use AgenticAi\Ch02\AgentConsole\ConnectivityProbe;
use AgenticAi\Ch02\AgentConsole\EnvironmentChecker;
use AgenticAi\Ch02\AgentConsole\EnvironmentReport;
use AgenticAi\Ch02\AgentConsole\Runtime;
use AgenticAi\Ch02\AgentConsole\ToolchainChecks;

require_once __DIR__ . '/FakeBinaryLocator.php';

/**
 * Builds a fully-injected checker for the tests that care about the *report*
 * rather than about the toolchain wiring: a current interpreter with every
 * required extension, no binaries on `PATH`, and whichever environment and
 * probe the case wants.
 *
 * Keeping the wiring here rather than repeating it in each test class is also
 * what keeps those classes below the repository's coupling limit.
 */
final readonly class ConsoleHarness
{
    public const string CURRENT_PHP = '8.3.29';

    /** @param array<string,string> $env */
    public function report(array $env = [], ?ConnectivityProbe $probe = null): EnvironmentReport
    {
        $toolchain = new ToolchainChecks(
            new Runtime(self::CURRENT_PHP, ToolchainChecks::REQUIRED_EXTENSIONS),
            new FakeBinaryLocator(),
        );

        return (new EnvironmentChecker($env, $toolchain, $probe))->report();
    }
}
