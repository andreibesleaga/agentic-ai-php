<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Integration;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\EtlException;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\AutoApprover;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\ValidationGate;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflow;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\HumanValidationNode;
use AgenticAi\Tests\Ch08\MultiAgentEtl\Support\PipelineHarness;
use NeuronAI\Workflow\Interrupt\WorkflowInterrupt;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/PipelineHarness.php';

/**
 * The chapter's centrepiece: `externalValidationRequired` → BLOCKED →
 * `getTasksByStatus('AWAITING_VALIDATION')` → `validateTask(id)` → resume.
 *
 * In this port the BLOCKED signal is NeuronAI's `WorkflowInterrupt`, thrown from
 * inside `HumanValidationNode`. Everything else reads the same as the TypeScript.
 */
final class WorkflowInterruptTest extends TestCase
{
    private PipelineHarness $harness;

    private EtlWorkflow $workflow;

    protected function setUp(): void
    {
        $this->harness = new PipelineHarness();
        $this->workflow = $this->harness->workflow();
    }

    private function blockedGate(): ValidationGate
    {
        try {
            $this->workflow->init()->run();
        } catch (WorkflowInterrupt $interrupt) {
            return new ValidationGate($interrupt);
        }

        self::fail('The workflow finished without asking for human validation.');
    }

    public function testTheLastCardStopsTheBoardAndWaitsForAHuman(): void
    {
        $gate = $this->blockedGate();

        $parked = $gate->getTasksByStatus(TaskStatus::AWAITING_VALIDATION);

        self::assertCount(1, $parked);
        self::assertSame('Compliance Review and ERP Load Preparation', $parked[0]->title);
        self::assertSame(TaskId::TASK4, $parked[0]->id);
    }

    public function testTheOtherThreeCardsAreAlreadyDoneWhenTheBoardBlocks(): void
    {
        $board = $this->blockedGate()->board();

        self::assertCount(3, $board->getTasksByStatus(TaskStatus::DONE));
        self::assertCount(0, $board->getTasksByStatus(TaskStatus::TODO));
    }

    public function testTheInterruptExplainsItselfToWhoeverHasToAnswerIt(): void
    {
        $request = $this->blockedGate()->approvalRequest();

        self::assertSame(HumanValidationNode::MESSAGE, $request->getMessage());
        self::assertCount(1, $request->getPendingActions());
        self::assertSame('Compliance Review and ERP Load Preparation', $request->getActions()[0]->name);
    }

    public function testValidatingACardThatIsNotWaitingIsRejected(): void
    {
        $gate = $this->blockedGate();

        $this->expectException(EtlException::class);
        $this->expectExceptionMessage("Task 'task1' is DONE, not AWAITING_VALIDATION.");
        $gate->validateTask(TaskId::TASK1);
    }

    public function testApprovalResumesInsideTheInterruptedNodeAndValidatesTheCard(): void
    {
        $gate = $this->blockedGate();
        $gate->validateTask(TaskId::TASK4);

        $state = $this->workflow->init($gate->approvalRequest())->run();

        // The node records VALIDATED; promoting it to DONE is the runner's job.
        self::assertSame(TaskStatus::VALIDATED, BoardState::read($state)->card(TaskId::TASK4)->status);
    }

    public function testAnUnapprovedBoardStaysBlockedWithNoPayload(): void
    {
        $gate = $this->blockedGate();

        // Resume without approving: the human said nothing, so nothing loads.
        $state = $this->workflow->init($gate->approvalRequest())->run();
        $board = BoardState::read($state);

        self::assertSame(WorkflowStatus::BLOCKED, $board->workflowStatus);
        self::assertSame(TaskStatus::AWAITING_VALIDATION, $board->card(TaskId::TASK4)->status);
    }

    public function testTheAutoApproverNarratesTheHandoverBeforeReleasingTheCard(): void
    {
        $gate = $this->blockedGate();

        (new AutoApprover($this->harness->output))->onWorkflowStatusChange(WorkflowStatus::BLOCKED, $gate);

        self::assertSame([
            ' Mandatory Human Intervention required for: Compliance Review and ERP Load Preparation',
            'Please review the payload before approving the database load.',
            '[Auto-Approve Demo] Triggering validation approval automatically...',
        ], $this->harness->output->lines);
        self::assertTrue($gate->approvalRequest()->getAction('task4')?->isApproved());
    }

    public function testAnyOtherWorkflowStatusLeavesTheBoardAlone(): void
    {
        $gate = $this->blockedGate();

        (new AutoApprover($this->harness->output))->onWorkflowStatusChange(WorkflowStatus::RUNNING, $gate);

        self::assertSame([], $this->harness->output->lines);
        self::assertCount(1, $gate->approvalRequest()->getPendingActions());
    }
}
