<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\TaskDefinition;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\AuditPrepared;
use NeuronAI\Workflow\Events\StopEvent;
use NeuronAI\Workflow\Interrupt\Action;
use NeuronAI\Workflow\Interrupt\ApprovalRequest;
use NeuronAI\Workflow\Interrupt\InterruptRequest;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * The Human-in-the-Loop gate — the whole reason this chapter's example exists.
 *
 * `$this->interrupt()` throws a `WorkflowInterrupt`. NeuronAI catches it in the
 * executor, serializes node + state + current event into persistence, and
 * rethrows so the caller can go and find a human. When the caller comes back with
 * `init($request)->run()`, execution restarts *inside this method*, at this line,
 * with the decisions filled in — which is precisely KaibanJS'
 * `BLOCKED → AWAITING_VALIDATION → validateTask(id) → resume` cycle, expressed as
 * a framework primitive instead of an event listener.
 *
 * This node deliberately holds no agent and no provider: it is the object the
 * framework serializes, so everything it owns is plain data.
 *
 * `$event` is not dead weight: its *type* is how the edge into this node is
 * declared, so the parameter must be named even though the body never reads it.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class HumanValidationNode extends Node
{
    public const string MESSAGE = 'Mandatory Human Intervention required before the ERP database load.';

    private const string ACTION_DESCRIPTION = 'Approve the final, audited JSON payload for ERP loading.';

    public function __construct(private readonly TaskDefinition $task)
    {
    }

    public function __invoke(AuditPrepared $event, WorkflowState $state): StopEvent
    {
        $decision = $this->interrupt(
            new ApprovalRequest(self::MESSAGE, [
                new Action($this->task->id->value, $this->task->title, self::ACTION_DESCRIPTION),
            ])
        );

        $board = BoardState::read($state);
        if (!$this->isApproved($decision, $this->task->id)) {
            // A human who declines leaves the card parked and the board BLOCKED.
            BoardState::write($state, $board->withWorkflowStatus(WorkflowStatus::BLOCKED));

            return new StopEvent('');
        }

        // AWAITING_VALIDATION → VALIDATED. The promotion to DONE belongs to the
        // runner resuming the board, exactly as in the TypeScript original.
        $board = $board->withStatus($this->task->id, TaskStatus::VALIDATED);
        BoardState::write($state, $board);

        return new StopEvent($board->card($this->task->id)->result);
    }

    private function isApproved(?InterruptRequest $decision, TaskId $id): bool
    {
        return $decision instanceof ApprovalRequest
            && ($decision->getAction($id->value)?->isApproved() ?? false);
    }
}
