<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Hitl;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\Console\Output;

/**
 * The TypeScript original's `onWorkflowStatusChange` listener, transcribed.
 *
 * ```ts
 * team.onWorkflowStatusChange((status) => {
 *   if (status === 'BLOCKED') {
 *     team.getTasksByStatus('AWAITING_VALIDATION').forEach(task => {
 *       …; setTimeout(() => team.validateTask(task.id), 3000);
 *     });
 *   }
 * });
 * ```
 *
 * Two things differ. The TypeScript approves from a 3-second `setTimeout` "to
 * demonstrate moving forward"; this approves inline — same board transitions, no
 * wall clock, which is what keeps the end-to-end test deterministic. And the
 * approval is recorded on the interrupt's `ApprovalRequest` rather than mutated
 * onto the board, because that request is what the resumed workflow reads.
 *
 * In a real console this is where you would block on a prompt.
 */
final readonly class AutoApprover
{
    public const string INTERVENTION_PREFIX = ' Mandatory Human Intervention required for: ';

    private const string REVIEW_NOTICE = 'Please review the payload before approving the database load.';

    private const string AUTO_APPROVE_NOTICE = '[Auto-Approve Demo] Triggering validation approval automatically...';

    public function __construct(private Output $output)
    {
    }

    public function onWorkflowStatusChange(WorkflowStatus $status, ValidationGate $gate): void
    {
        if ($status !== WorkflowStatus::BLOCKED) {
            return;
        }

        foreach ($gate->getTasksByStatus(TaskStatus::AWAITING_VALIDATION) as $card) {
            $this->announce($card);
            $gate->validateTask($card->id);
        }
    }

    private function announce(TaskCard $card): void
    {
        $this->output->line(self::INTERVENTION_PREFIX . $card->title);
        $this->output->line(self::REVIEW_NOTICE);
        $this->output->line(self::AUTO_APPROVE_NOTICE);
    }
}
