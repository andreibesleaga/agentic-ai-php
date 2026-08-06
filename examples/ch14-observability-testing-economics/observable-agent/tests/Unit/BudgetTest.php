<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;
use AgenticAi\Ch14\ObservableAgent\Loop\Guardrails;
use AgenticAi\Ch14\ObservableAgent\Loop\Result;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\AgentBuilder;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\Harness;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedAgentClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `tests/budget.test.ts` —
 * §14.9.1 acceptance (b), the three hard guardrails, seen through a whole run.
 *
 * Every one of these is a claim about money or about a hung process, so every
 * one asserts the *exact* reason string: those strings are the run's failure
 * taxonomy, and a taxonomy with a typo in it is not a taxonomy.
 * {@see GuardrailsTest} covers the same caps at the arithmetic level.
 */
final class BudgetTest extends TestCase
{
    private ?ScriptedAgentClient $client = null;

    #[Test]
    public function it_returns_budget_exhausted_once_total_tokens_hit_max_tokens(): void
    {
        // Two iterations each spending more than half the budget: the second
        // pushes the total past MAX_TOKENS, and the third iteration's guard
        // fires before any model call is made.
        $big = (int) ceil(Config::MAX_TOKENS / 2) + 1;
        $result = $this->execute([
            new ChatReply('thinking 1', 0, $big),
            new ChatReply('thinking 2', 0, $big),
            new ChatReply('noop'),
        ]);

        self::assertFalse($result->ok);
        self::assertSame(Guardrails::BUDGET_EXHAUSTED, $result->reason);
        self::assertSame('budget-exhausted', $result->reason);
        self::assertGreaterThanOrEqual(Config::MAX_TOKENS, $result->totalTokens());
    }

    #[Test]
    public function a_guardrail_trip_reports_the_iterations_actually_completed(): void
    {
        $half = (int) ceil(Config::MAX_TOKENS / 2) + 1;
        $result = $this->execute([
            new ChatReply('one', 0, $half),
            new ChatReply('two', 0, $half),
            new ChatReply('noop'),
        ]);

        self::assertSame(2, $result->iterations());
    }

    #[Test]
    public function the_budget_guard_fires_before_the_model_is_called_again(): void
    {
        // One call, then the guard — not two calls and then regret.
        $this->execute([new ChatReply('thinking', 0, Config::MAX_TOKENS), new ChatReply('noop')]);

        self::assertNotNull($this->client);
        self::assertSame(1, $this->client->calls());
    }

    #[Test]
    public function it_returns_iteration_cap_when_final_never_arrives(): void
    {
        $result = $this->execute([new ChatReply('still thinking', 1, 1)]);

        self::assertFalse($result->ok);
        self::assertSame('iteration-cap', $result->reason);
        self::assertSame(Config::MAX_ITERATIONS, $result->iterations());
        self::assertNotNull($this->client);
        self::assertSame(Config::MAX_ITERATIONS, $this->client->calls());
    }

    #[Test]
    public function it_returns_wall_clock_exceeded_when_the_clock_runs_past_the_cap(): void
    {
        // A clock that jumps two full caps on every read: no real waiting, and
        // no dependence on how fast this machine happens to be.
        $result = $this->execute([new ChatReply('noop')], Config::MAX_WALL_CLOCK_MS * 2.0);

        self::assertFalse($result->ok);
        self::assertSame('wall-clock-exceeded', $result->reason);
        self::assertSame(0, $result->totalTokens());
    }

    #[Test]
    public function a_guardrail_trip_is_a_typed_result_never_an_exception(): void
    {
        // The whole reason the loop's failure modes are data: a caller can
        // branch on them without a catch block, and the set is closed.
        $result = $this->execute([new ChatReply('still thinking', 1, 1)]);

        self::assertNull($result->output);
        self::assertContains($result->reason, [
            Guardrails::BUDGET_EXHAUSTED,
            Guardrails::WALL_CLOCK_EXCEEDED,
            Guardrails::ITERATION_CAP,
        ]);
    }

    /** @param list<ChatReply> $replies */
    private function execute(array $replies, float $stepMs = 0.0): Result
    {
        $this->client = new ScriptedAgentClient($replies);

        return (new AgentBuilder(new Harness(stepMs: $stepMs)))
            ->build($this->client, new ScriptedVerifierClient())
            ->run('test goal');
    }
}
