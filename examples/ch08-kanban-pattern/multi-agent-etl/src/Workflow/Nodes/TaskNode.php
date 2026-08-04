<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskResultInterpolator;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\TaskDefinition;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use NeuronAI\Agent\AgentInterface;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * One card's worth of work: TODO → DOING → (AWAITING_VALIDATION | DONE).
 *
 * KaibanJS' `Team.start()` owns this transition for every task; NeuronAI has no
 * such loop, so the transition lives in the node that does the work. That is the
 * shape of the whole port: the framework owns *execution and interruption*, this
 * example owns *the board*.
 *
 * Subclasses exist only to declare which event they consume and which they emit —
 * NeuronAI wires the graph by reflecting on the `__invoke` signature, so the edge
 * is the type, not a registration call.
 */
abstract class TaskNode extends Node
{
    public function __construct(
        protected readonly TaskDefinition $task,
        protected readonly AgentInterface $agent,
        protected readonly TaskResultInterpolator $interpolator = new TaskResultInterpolator(),
    ) {
    }

    /**
     * Run the card's agent and move the card. Any exception propagates: a failed
     * agent stops the board rather than leaving a half-written payload behind.
     */
    protected function work(WorkflowState $state): void
    {
        $board = BoardState::read($state);
        BoardState::write($state, $board->withStatus($this->task->id, TaskStatus::DOING));

        $answer = $this->agent
            ->chat(new UserMessage($this->prompt($board->results())))
            ->getMessage()
            ->getContent();

        $card = $board->card($this->task->id);
        BoardState::write(
            $state,
            $board
                ->withResult($this->task->id, $answer ?? '')
                ->withStatus($this->task->id, $card->statusAfterWork())
        );
    }

    /**
     * The task description with `{taskResult:taskN}` resolved, plus the expected
     * output — the two halves KaibanJS sends to an agent for one task.
     *
     * @param array<string, string> $results
     */
    private function prompt(array $results): string
    {
        return $this->interpolator->interpolate($this->task->description, $results)
            . "\n\nExpected output: " . $this->task->expectedOutput;
    }
}
