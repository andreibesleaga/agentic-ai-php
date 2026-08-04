<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Hitl;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\EtlException;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use NeuronAI\Workflow\Interrupt\ApprovalRequest;
use NeuronAI\Workflow\Interrupt\WorkflowInterrupt;

/**
 * What a blocked board looks like to the outside world.
 *
 * The TypeScript original does this with two Team methods —
 * `getTasksByStatus('AWAITING_VALIDATION')` to find the parked card and
 * `validateTask(id)` to release it. NeuronAI hands you a `WorkflowInterrupt`
 * instead, so this small object reads one and offers the same two calls, keeping
 * the vocabulary the chapter teaches.
 *
 * Approval is recorded on the `ApprovalRequest`, not on the board: the board the
 * resumed workflow will see is the snapshot NeuronAI serialized at the moment of
 * interruption, so a decision written to this side of the fence would be thrown
 * away. Handing the request back to `init()` is the supported channel — and it is
 * also what makes the approval auditable.
 */
final readonly class ValidationGate
{
    public const string APPROVAL_FEEDBACK = 'Auto-approved by the demo runner.';

    public function __construct(private WorkflowInterrupt $interrupt)
    {
    }

    /** The board exactly as it was when the workflow blocked. */
    public function board(): Board
    {
        return BoardState::read($this->interrupt->getState());
    }

    /**
     * @return list<TaskCard>
     */
    public function getTasksByStatus(TaskStatus $status): array
    {
        return $this->board()->getTasksByStatus($status);
    }

    /** The human's approval, in the form the workflow resumes from. */
    public function validateTask(TaskId $id): void
    {
        $status = $this->board()->card($id)->status;
        if ($status !== TaskStatus::AWAITING_VALIDATION) {
            throw new EtlException(
                "Task '{$id->value}' is {$status->value}, not " . TaskStatus::AWAITING_VALIDATION->value . '.'
            );
        }

        $action = $this->approvalRequest()->getAction($id->value)
            ?? throw new EtlException("The interrupt carries no approval action for task '{$id->value}'.");

        $action->approve(self::APPROVAL_FEEDBACK);
    }

    public function approvalRequest(): ApprovalRequest
    {
        $request = $this->interrupt->getRequest();
        if (!$request instanceof ApprovalRequest) {
            throw new EtlException('The workflow interrupted with a request this gate cannot answer.');
        }

        return $request;
    }
}
