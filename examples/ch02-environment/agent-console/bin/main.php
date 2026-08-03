<?php

declare(strict_types=1);

/**
 * Ch02 agent-console entry point — the PHP analogue of the TypeScript
 * workstation's `apps/agent-console` smoke app (`src/index.ts` +
 * `src/environment-report.ts`).
 *
 *   php examples/ch02-environment/agent-console/bin/main.php
 *
 * Prints an environment-readiness report for the PHP toolchain: interpreter
 * version, Composer on PATH, the extensions this repository's examples need,
 * the env vars they read, and a short non-fatal Ollama connectivity probe.
 *
 * This is the ONLY file that consults the real machine — everything the report
 * is built from is injected below, which is why the whole test suite runs
 * without touching the host or opening a socket.
 *
 * Always exits 0. A MISSING or UNREACHABLE line means an optional capability
 * (a hosted-model key, a local Ollama daemon) is not configured here; every
 * example in this repository already falls back to a deterministic offline
 * mode without either.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch02\AgentConsole\EnvironmentChecker;
use AgenticAi\Ch02\AgentConsole\OllamaProbe;
use AgenticAi\Ch02\AgentConsole\PathBinaryLocator;
use AgenticAi\Ch02\AgentConsole\ReportRenderer;
use AgenticAi\Ch02\AgentConsole\Runtime;
use AgenticAi\Ch02\AgentConsole\ToolchainChecks;

/** @var array<string,string> $env */
$env = getenv();

$checker = new EnvironmentChecker(
    env: $env,
    toolchain: new ToolchainChecks(
        new Runtime(PHP_VERSION, get_loaded_extensions()),
        new PathBinaryLocator(),
    ),
    probe: new OllamaProbe(),
);

echo (new ReportRenderer())->render($checker->report()), "\n";

exit(0);
