<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskResultInterpolator;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\TaskDefinition;
use NeuronAI\Agent\AgentInterface;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Workflow\WorkflowState;

/**
 * One card's worth of work: TODO → DOING → (AWAITING_VALIDATION | DONE).
 *
 * KaibanJS' `Team.start()` owns this transition for every task; NeuronAI has no
 * such loop, so the transition lives here and the nodes delegate to it. That is
 * the shape of the whole port: the framework owns *execution and interruption*,
 * this example owns *the board*.
 *
 * A collaborator rather than a base class, for a measured reason: when the four
 * task nodes shared a `TaskNode` parent, each sat three levels deep
 * (`Node` → `TaskNode` → concrete) and tripped the repository's
 * inheritance-depth limit. Composing the shared behaviour keeps every node one
 * level deep, and makes this class testable without a workflow around it.
 *
 * Where the card lands afterwards is the *card's* decision, not this class's —
 * see {@see \AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard::statusAfterWork()},
 * which is where KaibanJS' `externalValidationRequired: true` ends up.
 */
final readonly class CardWorker
{
    public function __construct(
        private TaskDefinition $task,
        private AgentInterface $agent,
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
