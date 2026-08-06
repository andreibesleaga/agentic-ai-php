<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\AgentBuilder;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\Harness;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedAgentClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `tests/circuit-breaker.test.ts` —
 * §14.9.1 acceptance (c), plus the assertions the TypeScript cannot easily
 * make about the span event.
 */
final class CircuitBreakerTest extends TestCase
{
    #[Test]
    public function it_degrades_from_primary_to_small_once_tokens_cross_the_threshold(): void
    {
        // Iteration 0 spends just over 75 % of MAX_TOKENS in one shot.
        // Iteration 1's guard sees the threshold and swaps the model *before*
        // the call, so the model recorded on call #1 is the small one.
        $client = new ScriptedAgentClient([
            new ChatReply('still thinking', 0, $this->justOverThreshold()),
            new ChatReply('FINAL: 42', 1, 1),
        ]);

        $result = (new AgentBuilder(new Harness()))
            ->build($client, new ScriptedVerifierClient('PASS'))
            ->run('test goal');

        self::assertGreaterThanOrEqual(2, $client->calls());
        self::assertSame(Config::DEFAULT_PRIMARY_MODEL, $client->models[0]);
        self::assertSame(Config::DEFAULT_SMALL_MODEL, $client->models[1]);
        self::assertTrue($result->ok);
        self::assertSame('42', $result->output);
    }

    #[Test]
    public function it_does_not_degrade_while_tokens_stay_below_the_threshold(): void
    {
        $client = new ScriptedAgentClient([new ChatReply('FINAL: ok', 0, 100)]);

        $result = (new AgentBuilder(new Harness()))
            ->build($client, new ScriptedVerifierClient('PASS'))
            ->run('test goal');

        self::assertTrue($result->ok);
        self::assertSame(Config::DEFAULT_PRIMARY_MODEL, $client->models[0]);
    }

    #[Test]
    public function the_degrade_is_recorded_as_a_span_event_not_only_as_a_model_swap(): void
    {
        // A breaker that fires invisibly is a bill you only understand later.
        $harness = new Harness();
        $justOver = $this->justOverThreshold();
        (new AgentBuilder($harness))->build(
            new ScriptedAgentClient([
                new ChatReply('still thinking', 0, $justOver),
                new ChatReply('FINAL: 42', 1, 1),
            ]),
            new ScriptedVerifierClient('PASS'),
        )->run('test goal');

        $root = $harness->tracer->span('agent.execute');
        self::assertNotNull($root);
        self::assertSame('circuit-breaker.degrade', $root->getEvents()[0]->getName());
        self::assertSame(
            [
                'from' => Config::DEFAULT_PRIMARY_MODEL,
                'to' => Config::DEFAULT_SMALL_MODEL,
                'totalTokens' => $justOver,
            ],
            $root->getEvents()[0]->getAttributes()->toArray(),
        );
    }

    #[Test]
    public function the_degrade_is_one_way_and_recorded_exactly_once(): void
    {
        $harness = new Harness();
        $client = new ScriptedAgentClient([
            new ChatReply('spending', 0, $this->justOverThreshold()),
            new ChatReply('still thinking'),
            new ChatReply('FINAL: done'),
        ]);

        (new AgentBuilder($harness))->build($client, new ScriptedVerifierClient('PASS'))->run('goal');

        $root = $harness->tracer->span('agent.execute');
        self::assertNotNull($root);
        self::assertCount(1, $root->getEvents());
        self::assertSame(Config::DEFAULT_SMALL_MODEL, $client->models[2]);
    }

    #[Test]
    public function a_degraded_run_still_produces_a_normal_successful_result(): void
    {
        // Degrading is not failing: the point of the breaker is that a
        // near-exhausted budget still yields *an* answer.
        $client = new ScriptedAgentClient([
            new ChatReply('spending', 0, $this->justOverThreshold()),
            new ChatReply('FINAL: cheaper answer', 1, 1),
        ]);

        $result = (new AgentBuilder(new Harness()))
            ->build($client, new ScriptedVerifierClient('PASS'))
            ->run('goal');

        self::assertTrue($result->ok);
        self::assertSame('cheaper answer', $result->output);
        self::assertNull($result->reason);
    }

    private function justOverThreshold(): int
    {
        return (int) ceil(Config::MAX_TOKENS * Config::DEGRADE_AT) + 1;
    }
}
