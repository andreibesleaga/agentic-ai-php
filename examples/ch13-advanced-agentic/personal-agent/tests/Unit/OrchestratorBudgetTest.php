<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\BudgetOptions;
use AgenticAi\Ch13\PersonalAgent\FailureReason;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;
use AgenticAi\Ch13\PersonalAgent\Usage;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FailingLlmClient;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FakeFileReader;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\OrchestratorHarness;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\ScriptedLlmClient;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\SlowFileReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FailingLlmClient.php';
require_once __DIR__ . '/../Support/FakeFileReader.php';
require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/OrchestratorHarness.php';
require_once __DIR__ . '/../Support/ScriptedLlmClient.php';
require_once __DIR__ . '/../Support/SequentialCodeGenerator.php';
require_once __DIR__ . '/../Support/SlowFileReader.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * §13.10.1 (e) — the guardrails, plus the provider-failure path.
 *
 * The shared shape of every case: a runaway loop stops with a *typed reason*
 * that a channel can render and an operator can act on, never with an unbounded
 * bill and never with an exception escaping into the adapter.
 */
final class OrchestratorBudgetTest extends TestCase
{
    /** @var list<OrchestratorHarness> */
    private array $harnesses = [];

    protected function tearDown(): void
    {
        foreach ($this->harnesses as $harness) {
            $harness->cleanup();
        }
    }

    #[Test]
    public function a_model_that_always_calls_a_tool_is_halted_at_the_iteration_cap(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::toolUse('t1', 'notes.md')]);

        $result = $this->harness(new BudgetOptions(maxIterations: 3))
            ->run($llm, new FakeFileReader(['notes.md' => 'x']));

        self::assertSame(FailureReason::BudgetExceeded, $result->reason);
        self::assertSame('iteration budget exhausted', $result->detail);
        self::assertSame(3, $llm->calls(), 'the cap is a hard stop, not an apology');
    }

    #[Test]
    public function a_verbose_model_is_halted_on_tokens(): void
    {
        $llm = new ScriptedLlmClient([
            new LlmCallResult(
                [new ToolUseBlock('t1', 'read_text_file', ['path' => 'notes.md'])],
                LlmCallResult::STOP_TOOL_USE,
                new Usage(inputTokens: 400, outputTokens: 400),
            ),
        ]);

        $result = $this->harness(new BudgetOptions(maxTokens: 1_000))
            ->run($llm, new FakeFileReader(['notes.md' => 'x']));

        self::assertSame('token budget exhausted', $result->detail);
    }

    #[Test]
    public function a_slow_run_is_halted_on_wall_clock_without_anyone_sleeping(): void
    {
        $harness = $this->harness(new BudgetOptions(maxWallClockMs: 100));

        $result = $harness->run(
            new ScriptedLlmClient([OrchestratorHarness::toolUse('t1', 'notes.md')]),
            new SlowFileReader($harness->clock, costMs: 1_000),
        );

        self::assertSame('wall-clock budget exhausted', $result->detail);
    }

    #[Test]
    public function the_reply_a_channel_prints_names_the_reason_and_the_detail(): void
    {
        $result = $this->harness(new BudgetOptions(maxIterations: 1))->run(
            new ScriptedLlmClient([OrchestratorHarness::toolUse('t1', 'notes.md')]),
            new FakeFileReader(['notes.md' => 'x']),
        );

        self::assertSame('Sorry — budget_exceeded. iteration budget exhausted', $result->reply());
    }

    #[Test]
    public function a_halted_run_still_carries_the_spans_it_managed_to_record(): void
    {
        $result = $this->harness(new BudgetOptions(maxIterations: 1))->run(
            new ScriptedLlmClient([OrchestratorHarness::toolUse('t1', 'notes.md')]),
            new FakeFileReader(['notes.md' => 'x']),
        );

        self::assertSame(
            ['pairing.check', 'llm.call', 'tool.read_text_file'],
            OrchestratorHarness::spanNames($result),
        );
    }

    #[Test]
    public function a_broken_model_client_becomes_a_typed_llm_error_not_an_exception(): void
    {
        $result = $this->harness()->run(new FailingLlmClient(), new FakeFileReader());

        self::assertSame(FailureReason::LlmError, $result->reason);
        self::assertSame('The model call failed.', $result->detail);
        self::assertStringNotContainsString(FailingLlmClient::MESSAGE, $result->detail);
    }

    #[Test]
    public function a_failed_model_call_is_still_a_span_with_the_error_on_it(): void
    {
        $result = $this->harness()->run(new FailingLlmClient(), new FakeFileReader());

        $span = $result->trace()[1];
        self::assertSame('llm.call', $span->name);
        self::assertSame(\RuntimeException::class, $span->attrs['error']);
    }

    private function harness(BudgetOptions $budget = new BudgetOptions()): OrchestratorHarness
    {
        $harness = new OrchestratorHarness(budget: $budget);
        $this->harnesses[] = $harness;

        return $harness;
    }
}
