<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Unit;

use AgenticAi\Ch02\AgentConsole\CheckResult;
use AgenticAi\Ch02\AgentConsole\EnvironmentReport;
use AgenticAi\Ch02\AgentConsole\LocalModels;
use AgenticAi\Ch02\AgentConsole\Status;
use AgenticAi\Tests\Ch02\AgentConsole\Support\ConsoleHarness;
use PHPUnit\Framework\TestCase;

// See ToolchainChecksTest for why the doubles are required rather than autoloaded.
require_once __DIR__ . '/../Support/ConsoleHarness.php';

/**
 * Ported from the TypeScript original's `environment-report.test.ts`: the
 * documented local-first defaults, and the env-var table this port adds around
 * them.
 *
 * The connectivity probe has its own test class; this one never supplies a
 * probe, so nothing here can open a socket.
 */
final class EnvironmentCheckerTest extends TestCase
{
    /** @param array<string,string> $env */
    private function report(array $env = []): EnvironmentReport
    {
        return (new ConsoleHarness())->report($env);
    }

    /** @param array<string,string> $env */
    private function check(string $name, array $env = []): CheckResult
    {
        $check = $this->report($env)->check($name);
        self::assertNotNull($check, "report is missing the '{$name}' check");

        return $check;
    }

    // --- ported from environment-report.test.ts ---------------------------

    public function testItUsesTheDocumentedLocalFirstDefaults(): void
    {
        $models = $this->report()->models;

        self::assertSame('http://127.0.0.1:11434', $models->ollamaHost);
        self::assertSame('qwen2.5-coder:7b', $models->chatModel);
        self::assertSame('qwen2.5-coder:1.5b', $models->autocompleteModel);
    }

    public function testItExposesEveryExpectedCheckNameInOrder(): void
    {
        $names = array_map(
            static fn (CheckResult $check): string => $check->name,
            $this->report()->checks,
        );

        self::assertSame([
            'php-version',
            'composer',
            'php-extensions',
            'OLLAMA_HOST',
            'DEFAULT_CHAT_MODEL',
            'DEFAULT_AUTOCOMPLETE_MODEL',
            'OPENAI_API_KEY',
            'OPENROUTER_API_KEY',
            'ollama-connectivity',
        ], $names);
    }

    // --- the env-var table ------------------------------------------------

    public function testAConfigVarFallsBackToItsDocumentedDefault(): void
    {
        $check = $this->check('OLLAMA_HOST');

        self::assertSame(Status::Ok, $check->status);
        self::assertStringContainsString(LocalModels::DEFAULT_OLLAMA_HOST, $check->detail);
        self::assertStringContainsString('not set, using default', $check->detail);
    }

    public function testAConfigVarReportsAnOverriddenValue(): void
    {
        $report = $this->report(['OLLAMA_HOST' => 'http://example.internal:11434']);
        $check = $report->check('OLLAMA_HOST');

        self::assertNotNull($check);
        self::assertSame('http://example.internal:11434', $check->detail);
        self::assertSame('http://example.internal:11434', $report->models->ollamaHost);
    }

    public function testAWhitespaceOnlyConfigVarIsTreatedAsUnset(): void
    {
        self::assertSame(
            LocalModels::DEFAULT_CHAT_MODEL,
            $this->report(['DEFAULT_CHAT_MODEL' => '   '])->models->chatModel,
        );
    }

    public function testAMissingSecretIsReportedWithoutFailingTheRun(): void
    {
        $check = $this->check('OPENAI_API_KEY');

        self::assertSame(Status::Missing, $check->status);
        self::assertStringContainsString('optional', $check->detail);
    }

    public function testAPresentSecretIsNeverEchoed(): void
    {
        $check = $this->check('OPENROUTER_API_KEY', ['OPENROUTER_API_KEY' => 'sk-or-super-secret']);

        self::assertSame(Status::Ok, $check->status);
        self::assertStringNotContainsString('sk-or-super-secret', $check->detail);
    }

    public function testAnUnknownCheckNameResolvesToNull(): void
    {
        self::assertNull($this->report()->check('no-such-check'));
    }
}
