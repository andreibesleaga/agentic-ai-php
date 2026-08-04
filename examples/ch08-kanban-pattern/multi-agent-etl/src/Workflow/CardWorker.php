<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskResultInterpolator;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\TaskDefinition;
use NeuronAI\Agent\AgentInterface;
use NeuronAI\Chat\Messages\UserMessage;

/**
 * One card's worth of work: TODO → DOING → (AWAITING_VALIDATION | DONE).
 *
 * KaibanJS' `Team.start()` owns this transition for every task; NeuronAI has no
 * such loop, so the transition lives here and the nodes call it. That is the
 * shape of the whole port: the framework owns *execution and interruption*, this
 * example owns *the board*.
 *
 * `$statusAfterWork` is where KaibanJS' `externalValidationRequired: true` ends
 * up. A card that needs a human parks in AWAITING_VALIDATION instead of going
 * straight to DONE; see {@see \AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflowFactory}.
 *
 * A collaborator rather than a base class on purpose: the nodes stay one level
 * deep, and the same worker is testable without a workflow around it.
 */
final readonly class CardWorker
{
    public function __construct(
        private TaskDefinition $task,
        private AgentInterface $agent,
        private TaskStatus $statusAfterWork = TaskStatus::DONE,
        private TaskResultInterpolator $interpolator = new TaskResultInterpolator(),
    ) {
    }

    /**
     * Run the card's agent and move the card. Any exception propagates: a failed
     * agent stops the board rather than leaving a half-written payload behind.
     */
    public function work(WorkflowState $state): void
    {
        $board = BoardState::read($state);
        BoardState::write($state, $board->withStatus($this->task->id, TaskStatus::DOING));

        $answer = $this->agent
            ->chat(new UserMessage($this->prompt($board->results())))
            ->getMessage()
            ->getContent();

        BoardState::write(
            $state,
            $board
                ->withResult($this->task->id, $answer ?? '')
                ->withStatus($this->task->id, $this->statusAfterWork)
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
