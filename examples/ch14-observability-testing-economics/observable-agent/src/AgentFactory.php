<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

use AgenticAi\Ch14\ObservableAgent\Loop\Agent;
use AgenticAi\Ch14\ObservableAgent\Loop\Guardrails;
use AgenticAi\Ch14\ObservableAgent\Loop\Planner;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use AgenticAi\Ch14\ObservableAgent\Verification\Verifier;

/**
 * The composition root: the one place the loop's stack and the verifier's
 * stack are assembled into a runnable agent.
 *
 * This is also the one place where the two-client split *could* be broken, and
 * it is written so that breaking it would be obvious. The loop gets whatever
 * {@see ClientFactory::agentClient()} returns; the verifier gets whatever
 * {@see ClientFactory::verifierClient()} returns; the two return unrelated
 * types built from unrelated HTTP stacks, so there is nothing to accidentally
 * share.
 */
final readonly class AgentFactory
{
    public function __construct(private ClientFactory $clients = new ClientFactory())
    {
    }

    public function make(Tracer $tracer, Clock $clock): Agent
    {
        return new Agent(
            new Planner($this->clients->agentClient(), $tracer),
            new Verifier($this->clients->verifierClient(), $tracer),
            new Guardrails($clock),
            $tracer,
        );
    }
}
