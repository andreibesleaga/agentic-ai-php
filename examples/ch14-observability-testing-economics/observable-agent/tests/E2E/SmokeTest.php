<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\E2E;

use AgenticAi\Ch14\ObservableAgent\AgentFactory;
use AgenticAi\Ch14\ObservableAgent\Loop\Result;
use AgenticAi\Ch14\ObservableAgent\MonotonicClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Live smoke test: one real run against OpenRouter, exercising both stacks —
 * the loop through `openai-php/client` and the verifier through the official
 * `anthropic-ai/sdk`.
 *
 * Asserts only shape, never content. Skipped cleanly unless both
 * RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY are set, and never run by the
 * default keyless `ch14` suite, which excludes the `live` group.
 */
#[Group('live')]
final class SmokeTest extends TestCase
{
    #[Test]
    public function a_real_run_produces_a_typed_result_within_the_guardrails(): void
    {
        $result = $this->runLive('What is 2 + 2? Reply with one short sentence ending in FINAL: <answer>.');

        self::assertGreaterThan(0, $result->iterations());
        self::assertLessThanOrEqual(8, $result->iterations());
        self::assertGreaterThan(0, $result->totalTokens());
        self::assertLessThan(50_000, $result->totalTokens());
    }

    #[Test]
    public function a_real_run_emits_a_plan_span_and_a_verifier_span(): void
    {
        $tracer = new Tracer(new MonotonicClock(), new ConsoleSpanExporter(silent: true));
        $clock = new MonotonicClock();
        $this->requireLive();

        (new AgentFactory())->make($tracer, $clock)->run('Say hello. End with FINAL: <greeting>.');

        self::assertNotNull($tracer->span('agent.plan'));
        self::assertNotNull($tracer->span('verifier.check'));
        self::assertNotNull($tracer->span('agent.execute'));
    }

    private function runLive(string $goal): Result
    {
        $this->requireLive();
        $clock = new MonotonicClock();

        return (new AgentFactory())->make(new Tracer($clock, new ConsoleSpanExporter(silent: true)), $clock)->run($goal);
    }

    private function requireLive(): void
    {
        $runLive = getenv('RUN_LIVE_TESTS');
        $apiKey = getenv('OPENROUTER_API_KEY');

        if ($runLive !== '1' || $apiKey === false || $apiKey === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY to run this live smoke test.');
        }
    }
}
