<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Integration;

use AgenticAi\Tests\Ch15\ComplianceProxy\Support\ProxyHarness;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\TempFiles;

/**
 * A running proxy per test, with its own audit log under the system temp
 * directory.
 *
 * Each test gets a fresh stack rather than a shared one: the audit log is
 * append-only and the rate limiter is stateful, so a shared instance would make
 * the suite order-dependent — and this repository runs its tests in random order
 * on purpose.
 *
 * A trait rather than an abstract base class: `TestCase` already has a parent,
 * and a third level of inheritance to share four lines of fixture code is
 * exactly what the repository's depth limit exists to prevent.
 */
trait ProxySuite
{
    protected string $directory;

    protected ProxyHarness $proxy;

    protected function setUp(): void
    {
        $this->directory = TempFiles::directory();
        $this->proxy = ProxyHarness::create($this->directory);
    }

    protected function tearDown(): void
    {
        TempFiles::remove($this->directory);
    }

    /** A second proxy with its own audit log, for the cases that need other limits. */
    protected function subdirectory(string $name): string
    {
        $path = $this->directory . '/' . $name;
        mkdir($path, 0o700);

        return $path;
    }
}
