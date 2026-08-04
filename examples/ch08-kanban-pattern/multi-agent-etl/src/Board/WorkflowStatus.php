<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

/**
 * The state of the board as a whole, mirroring KaibanJS' workflow statuses.
 *
 * `BLOCKED` is the interesting one: it is what a Human-in-the-Loop gate looks
 * like from the orchestrator's point of view. In this port it is the state the
 * pipeline reports while NeuronAI's `WorkflowInterrupt` is in flight — the
 * framework has no status of its own, only "running" and "threw an interrupt".
 */
enum WorkflowStatus: string
{
    case RUNNING = 'RUNNING';
    case BLOCKED = 'BLOCKED';
    case FINISHED = 'FINISHED';
    case ERRORED = 'ERRORED';
}
