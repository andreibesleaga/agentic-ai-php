<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\EtlException;
use PHPUnit\Framework\TestCase;

/**
 * The board is the part of Chapter 8 that NeuronAI does not supply, so it carries
 * the tests NeuronAI's own suite would otherwise cover.
 */
final class BoardTest extends TestCase
{
    private function board(): Board
    {
        return Board::fromCards(
            new TaskCard(TaskId::TASK1, 'PDF Invoice Extraction'),
            new TaskCard(TaskId::TASK2, 'XLS Procurement Record Extraction'),
            new TaskCard(TaskId::TASK3, 'Data Normalization and Reconciliation'),
            new TaskCard(TaskId::TASK4, 'Compliance Review and ERP Load Preparation', externalValidationRequired: true),
        );
    }

    public function testItStartsWithEveryCardInTodoAndTheWorkflowRunning(): void
    {
        $board = $this->board();

        self::assertCount(4, $board->getTasksByStatus(TaskStatus::TODO));
        self::assertSame(WorkflowStatus::RUNNING, $board->workflowStatus);
    }

    public function testItMovesOneCardWithoutTouchingTheOthers(): void
    {
        $board = $this->board()->withStatus(TaskId::TASK1, TaskStatus::DONE);

        self::assertSame(TaskStatus::DONE, $board->card(TaskId::TASK1)->status);
        self::assertCount(3, $board->getTasksByStatus(TaskStatus::TODO));
    }

    public function testItOffersOnlyFinishedResultsForInterpolation(): void
    {
        $board = $this->board()
            ->withResult(TaskId::TASK1, 'invoice summary')
            ->withStatus(TaskId::TASK1, TaskStatus::DONE)
            ->withResult(TaskId::TASK2, 'pricing rows');

        self::assertSame(['task1' => 'invoice summary'], $board->results());
    }

    public function testThePayloadIsTheResultOfTheLastCard(): void
    {
        $board = $this->board()
            ->withResult(TaskId::TASK3, 'intermediate json')
            ->withResult(TaskId::TASK4, 'final payload');

        self::assertSame('final payload', $board->payload());
    }

    public function testACardNeedingValidationParksInsteadOfFinishing(): void
    {
        self::assertSame(TaskStatus::AWAITING_VALIDATION, $this->board()->card(TaskId::TASK4)->statusAfterWork());
        self::assertSame(TaskStatus::DONE, $this->board()->card(TaskId::TASK1)->statusAfterWork());
    }

    public function testResumingPromotesValidatedCardsToDoneAndFinishesTheWorkflow(): void
    {
        $board = $this->board();
        foreach ([TaskId::TASK1, TaskId::TASK2, TaskId::TASK3] as $id) {
            $board = $board->withStatus($id, TaskStatus::DONE);
        }

        $resumed = $board->withStatus(TaskId::TASK4, TaskStatus::VALIDATED)->resume();

        self::assertSame(WorkflowStatus::FINISHED, $resumed->workflowStatus);
        self::assertCount(4, $resumed->getTasksByStatus(TaskStatus::DONE));
    }

    public function testResumingLeavesTheWorkflowBlockedWhileACardIsStillParked(): void
    {
        $resumed = $this->board()->withStatus(TaskId::TASK4, TaskStatus::AWAITING_VALIDATION)->resume();

        self::assertSame(WorkflowStatus::BLOCKED, $resumed->workflowStatus);
    }

    public function testAskingForACardThatIsNotOnTheBoardIsAnError(): void
    {
        $board = Board::fromCards(new TaskCard(TaskId::TASK1, 'PDF Invoice Extraction'));

        $this->expectException(EtlException::class);
        $board->card(TaskId::TASK4);
    }
}
