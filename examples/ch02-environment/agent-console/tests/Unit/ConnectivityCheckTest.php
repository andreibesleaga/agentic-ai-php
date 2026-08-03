<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Unit;

use AgenticAi\Ch02\AgentConsole\CheckResult;
use AgenticAi\Ch02\AgentConsole\ConnectivityProbe;
use AgenticAi\Ch02\AgentConsole\Status;
use AgenticAi\Tests\Ch02\AgentConsole\Support\ConsoleHarness;
use AgenticAi\Tests\Ch02\AgentConsole\Support\FakeProbe;
use PHPUnit\Framework\TestCase;

// See ToolchainChecksTest for why the doubles are required rather than autoloaded.
require_once __DIR__ . '/../Support/ConsoleHarness.php';
require_once __DIR__ . '/../Support/FakeProbe.php';

/**
 * The `ollama-connectivity` check — the one place the report reaches outside
 * the process, and therefore the one that most needs a seam. Every case here
 * injects its answer, so the suite never opens a socket. The real probe is
 * exercised in `tests/Integration/OllamaProbeTest.php`.
 */
final class ConnectivityCheckTest extends TestCase
{
    /** @param array<string,string> $env */
    private function check(?ConnectivityProbe $probe, array $env = []): CheckResult
    {
        $check = (new ConsoleHarness())->report($env, $probe)->check('ollama-connectivity');
        self::assertNotNull($check);

        return $check;
    }

    public function testItReportsOkWhenSomethingAnswers(): void
    {
        self::assertSame(Status::Ok, $this->check(new FakeProbe(true))->status);
    }

    public function testItReportsUnreachableWhenNothingAnswers(): void
    {
        self::assertSame(Status::Unreachable, $this->check(new FakeProbe(false))->status);
    }

    public function testItIsSkippedWhenNoProbeIsSupplied(): void
    {
        $check = $this->check(null);

        self::assertSame(Status::Skipped, $check->status);
        self::assertSame('no probe supplied', $check->detail);
    }

    public function testAThrowingProbeIsReportedAsUnreachableAndNeverPropagates(): void
    {
        $check = $this->check(new FakeProbe(false, throws: true));

        self::assertSame(Status::Unreachable, $check->status);
        self::assertStringContainsString('connection timed out', $check->detail);
    }

    public function testItProbesTheResolvedHostRatherThanTheDefault(): void
    {
        $check = $this->check(new FakeProbe(false), ['OLLAMA_HOST' => 'http://example.internal:9999']);

        self::assertSame('http://example.internal:9999', $check->detail);
    }
}
