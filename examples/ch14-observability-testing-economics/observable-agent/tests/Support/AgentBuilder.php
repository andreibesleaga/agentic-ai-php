<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\Loop\Agent;
use AgenticAi\Ch14\ObservableAgent\Loop\AgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\Guardrails;
use AgenticAi\Ch14\ObservableAgent\Loop\Planner;
use AgenticAi\Ch14\ObservableAgent\Verification\Verifier;
use AgenticAi\Ch14\ObservableAgent\Verification\VerifierClient;

/**
 * Assembles an offline agent inside a {@see Harness}.
 *
 * Mirrors `AgentFactory` — the production composition root — with the two
 * client stacks replaced by scripted doubles. Note that the two arguments are
 * still of *unrelated* types: even in the tests there is no way to hand the
 * loop and the verifier the same object.
 */
final class AgentBuilder
{
    public function __construct(private readonly Harness $harness)
    {
    }

    public function build(AgentClient $client, VerifierClient $verifier): Agent
    {
        return new Agent(
            new Planner($client, $this->harness->tracer),
            new Verifier($verifier, $this->harness->tracer),
            new Guardrails($this->harness->clock),
            $this->harness->tracer,
        );
    }
}
