<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;
use AgenticAi\Ch14\ObservableAgent\Tracing\SpanStatus;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\AgentBuilder;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\Harness;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedAgentClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * §14.9.1 acceptance (a): *every step emits a span*.
 *
 * The TypeScript original has no test for this — its spans go to an OTel
 * exporter, which is awkward to assert against. Making the tracer record as
 * well as print turns criterion (a) from a claim in a README into an
 * assertion, and that is the most useful thing this port adds to the chapter.
 */
final class TracingTest extends TestCase
{
    #[Test]
    public function a_successful_run_emits_all_three_spans(): void
    {
        $harness = $this->traced('FINAL: 42', 'PASS');

        $names = array_map(static fn (object $span): string => $span->name, $harness->tracer->spans());

        // Completion order: children first, exactly as OTel's console exporter
        // prints them with a simple (unbatched) span processor.
        self::assertSame(['agent.plan', 'verifier.check', 'agent.execute'], $names);
    }

    #[Test]
    public function the_plan_span_carries_the_genai_semantic_convention_attributes(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.plan');

        self::assertNotNull($span);
        self::assertSame(0, $span->attributes()['agent.iteration']);
        self::assertSame('openrouter', $span->attributes()['gen_ai.system']);
        self::assertSame('chat', $span->attributes()['gen_ai.operation.name']);
        self::assertSame(Config::DEFAULT_PRIMARY_MODEL, $span->attributes()['gen_ai.request.model']);
        self::assertSame(5, $span->attributes()['gen_ai.usage.input_tokens']);
        self::assertSame(7, $span->attributes()['gen_ai.usage.output_tokens']);
    }

    #[Test]
    public function no_span_ever_carries_message_content(): void
    {
        // §14.2.3's privacy default, enforced structurally rather than by a
        // config flag: there is no code path that puts a prompt on a span.
        foreach ($this->traced('FINAL: a very secret answer', 'PASS')->tracer->spans() as $span) {
            foreach ($span->attributes() as $value) {
                self::assertStringNotContainsString('secret', (string) $value);
            }
        }
    }

    #[Test]
    public function the_root_span_records_the_goal_length_but_not_the_goal(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(strlen('the goal'), $span->attributes()['agent.goal_length']);
        self::assertArrayNotHasKey('agent.goal', $span->attributes());
    }

    #[Test]
    public function a_successful_run_closes_the_root_span_ok(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(SpanStatus::Ok, $span->status());
        self::assertSame('final_answer', $span->attributes()['agent.decision']);
    }

    #[Test]
    public function a_rejected_run_closes_the_root_span_with_an_error_status(): void
    {
        $span = $this->traced('FINAL: 42', 'REJECT: nope')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(SpanStatus::Error, $span->status());
        self::assertSame('verifier-rejected', $span->statusMessage());
    }

    #[Test]
    public function a_guardrail_trip_closes_the_root_span_with_the_reason(): void
    {
        $harness = new Harness();
        (new AgentBuilder($harness))->build(
            new ScriptedAgentClient([new ChatReply('thinking', 0, Config::MAX_TOKENS), new ChatReply('x')]),
            new ScriptedVerifierClient(),
        )->run('the goal');

        $span = $harness->tracer->span('agent.execute');
        self::assertNotNull($span);
        self::assertSame(SpanStatus::Error, $span->status());
        self::assertSame('budget-exhausted', $span->statusMessage());
    }

    #[Test]
    public function every_iteration_emits_its_own_plan_span(): void
    {
        $harness = new Harness();
        (new AgentBuilder($harness))->build(
            new ScriptedAgentClient([new ChatReply('still thinking', 1, 1)]),
            new ScriptedVerifierClient(),
        )->run('the goal');

        $planSpans = array_filter(
            $harness->tracer->spans(),
            static fn (object $span): bool => $span->name === 'agent.plan',
        );

        self::assertCount(Config::MAX_ITERATIONS, $planSpans);
    }

    #[Test]
    public function spans_are_nested_by_depth(): void
    {
        $harness = $this->traced('FINAL: 42', 'PASS');

        self::assertSame(1, $harness->tracer->span('agent.plan')?->depth);
        self::assertSame(1, $harness->tracer->span('verifier.check')?->depth);
        self::assertSame(0, $harness->tracer->span('agent.execute')?->depth);
    }

    private function traced(string $reply, string $verdict): Harness
    {
        $harness = new Harness();
        (new AgentBuilder($harness))->build(
            new ScriptedAgentClient([new ChatReply($reply, 5, 7)]),
            new ScriptedVerifierClient($verdict),
        )->run('the goal');

        return $harness;
    }
}
