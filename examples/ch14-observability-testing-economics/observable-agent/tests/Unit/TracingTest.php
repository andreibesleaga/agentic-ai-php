<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\AgentBuilder;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\Harness;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedAgentClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * §14.9.1 acceptance (a): *every step emits a span*.
 *
 * The TypeScript original has no test for this — its spans go to an OTel
 * exporter, which is awkward to assert against. This port keeps the real SDK
 * *and* the assertion, by exporting into a silent {@see
 * \AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter} and reading the
 * `SpanData` the SDK produced. Every assertion below is therefore about what a
 * collector would receive, not about what the example printed.
 */
final class TracingTest extends TestCase
{
    #[Test]
    public function a_successful_run_emits_all_three_spans(): void
    {
        $harness = $this->traced('FINAL: 42', 'PASS');

        $names = array_map(
            static fn (SpanDataInterface $span): string => $span->getName(),
            $harness->tracer->spans(),
        );

        // Completion order: children first, because a `SimpleSpanProcessor`
        // exports a span the moment it ends.
        self::assertSame(['agent.plan', 'verifier.check', 'agent.execute'], $names);
    }

    #[Test]
    public function the_plan_span_carries_the_genai_semantic_convention_attributes(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.plan');

        self::assertNotNull($span);
        $attributes = $span->getAttributes();
        self::assertSame(0, $attributes->get('agent.iteration'));
        self::assertSame('openrouter', $attributes->get('gen_ai.system'));
        self::assertSame('chat', $attributes->get('gen_ai.operation.name'));
        self::assertSame(Config::DEFAULT_PRIMARY_MODEL, $attributes->get('gen_ai.request.model'));
        self::assertSame(5, $attributes->get('gen_ai.usage.input_tokens'));
        self::assertSame(7, $attributes->get('gen_ai.usage.output_tokens'));
    }

    #[Test]
    public function no_span_ever_carries_message_content(): void
    {
        // §14.2.3's privacy default, enforced structurally rather than by a
        // config flag: there is no code path that puts a prompt on a span, and
        // the SDK cannot add one — auto-instrumentation is not wired here.
        foreach ($this->traced('FINAL: a very secret answer', 'PASS')->tracer->spans() as $span) {
            foreach ($span->getAttributes()->toArray() as $value) {
                self::assertStringNotContainsString('secret', (string) $value);
            }
            foreach ($span->getEvents() as $event) {
                foreach ($event->getAttributes()->toArray() as $value) {
                    self::assertStringNotContainsString('secret', (string) $value);
                }
            }
        }
    }

    #[Test]
    public function the_root_span_records_the_goal_length_but_not_the_goal(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(strlen('the goal'), $span->getAttributes()->get('agent.goal_length'));
        self::assertFalse($span->getAttributes()->has('agent.goal'));
    }

    #[Test]
    public function a_successful_run_closes_the_root_span_ok(): void
    {
        $span = $this->traced('FINAL: 42', 'PASS')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(StatusCode::STATUS_OK, $span->getStatus()->getCode());
        self::assertSame('final_answer', $span->getAttributes()->get('agent.decision'));
    }

    #[Test]
    public function a_rejected_run_closes_the_root_span_with_an_error_status(): void
    {
        $span = $this->traced('FINAL: 42', 'REJECT: nope')->tracer->span('agent.execute');

        self::assertNotNull($span);
        self::assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        self::assertSame('verifier-rejected', $span->getStatus()->getDescription());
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
        self::assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        self::assertSame('budget-exhausted', $span->getStatus()->getDescription());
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
            static fn (SpanDataInterface $span): bool => $span->getName() === 'agent.plan',
        );

        self::assertCount(Config::MAX_ITERATIONS, $planSpans);
    }

    #[Test]
    public function the_two_step_spans_are_children_of_the_root_span(): void
    {
        // Replaces an assertion on a hand-maintained `depth` integer: with the
        // real SDK the nesting is a parent span id, which is what a backend
        // reassembles the tree from.
        $harness = $this->traced('FINAL: 42', 'PASS');
        $root = $harness->tracer->span('agent.execute');

        self::assertNotNull($root);
        self::assertFalse($root->getParentContext()->isValid());
        self::assertSame($root->getSpanId(), $harness->tracer->span('agent.plan')?->getParentSpanId());
        self::assertSame($root->getSpanId(), $harness->tracer->span('verifier.check')?->getParentSpanId());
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
