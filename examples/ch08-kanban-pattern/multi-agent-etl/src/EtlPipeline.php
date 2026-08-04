<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\AutoApprover;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\ValidationGate;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\EtlTasks;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\TaskDefinition;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflow;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflowFactory;
use NeuronAI\Workflow\Interrupt\WorkflowInterrupt;
use NeuronAI\Workflow\WorkflowState;
use Throwable;

use function array_map;

/**
 * The ETL run, start to finish — the port of the TypeScript original's section 5,
 * "Execution and Real-Time State Monitoring".
 *
 * The shape of the run is the chapter's whole point:
 *
 *   1. `init()->run()` walks the graph until QA Gamma's card asks for a human.
 *   2. `HumanValidationNode` calls `interrupt()`, which throws a
 *      `WorkflowInterrupt` after NeuronAI has persisted the board.
 *   3. The board is now BLOCKED; the auto-approver plays the human's part —
 *      list AWAITING_VALIDATION, review, `validateTask(id)`.
 *   4. `init($request)->run()` resumes *inside the interrupted node*, with the
 *      approval attached, and the board runs on to FINISHED.
 *
 * KaibanJS does the same four steps with a status listener; NeuronAI does them
 * with an exception and a resume token. The board sees no difference.
 */
final readonly class EtlPipeline
{
    public const string TEAM_NAME = 'Enterprise Document Processing Pipeline';

    public function __construct(
        private EtlWorkflowFactory $workflows,
        private AutoApprover $approver,
    ) {
    }

    public function run(): PipelineResult
    {
        $workflow = $this->workflows->create(BoardState::initial(self::freshBoard()));

        try {
            $state = $this->execute($workflow);
        } catch (Throwable $error) {
            // Not the fallback arm: a provider failure is already handled inside
            // the provider. Reaching here means the *board* broke, which is an
            // ERRORED workflow and a non-zero exit, never a silent success.
            return new PipelineResult(
                BoardState::read($workflow->resolveState())->withWorkflowStatus(WorkflowStatus::ERRORED),
                $error::class . ': ' . $error->getMessage(),
            );
        }

        return new PipelineResult(BoardState::read($state)->resume());
    }

    /** The board as it looks before anything has run: four cards, all in TODO. */
    public static function freshBoard(): Board
    {
        return Board::of(
            ...array_map(static fn (TaskDefinition $task) => $task->toCard(), EtlTasks::all())
        );
    }

    /**
     * Run, and if the board blocks on a human, get an answer and resume.
     *
     * @throws Throwable when the workflow itself fails
     */
    private function execute(EtlWorkflow $workflow): WorkflowState
    {
        try {
            return $workflow->init()->run();
        } catch (WorkflowInterrupt $interrupt) {
            $gate = new ValidationGate($interrupt);
            $this->approver->onWorkflowStatusChange(WorkflowStatus::BLOCKED, $gate);

            return $workflow->init($gate->approvalRequest())->run();
        }
    }
}
