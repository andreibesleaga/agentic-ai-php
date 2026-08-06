<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\BoardPresenter;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;

use function explode;

use PHPUnit\Framework\TestCase;

use function substr_count;
use function trim;

/**
 * The ASCII board is the chapter's visual, so its shape is asserted, not eyeballed.
 */
final class BoardPresenterTest extends TestCase
{
    private const string TEAM = 'Enterprise Document Processing Pipeline';

    private function render(Board $board): string
    {
        return (new BoardPresenter())->render(self::TEAM, $board);
    }

    public function testTheHeaderNamesTheTeamAndTheWorkflowStatus(): void
    {
        $lines = explode("\n", $this->render(Board::fromCards(new TaskCard(TaskId::TASK1, 'PDF Invoice Extraction'))));

        self::assertSame(self::TEAM . ' [RUNNING]', $lines[0]);
    }

    public function testItDrawsAllFiveColumnsInBoardOrder(): void
    {
        $header = explode("\n", $this->render(Board::fromCards(new TaskCard(TaskId::TASK1, 'x'))))[2];

        foreach (TaskStatus::cases() as $status) {
            self::assertStringContainsString($status->value, $header);
        }

        self::assertSame(6, substr_count($header, '|'));
    }

    public function testACardIsDrawnInTheColumnItsStatusNames(): void
    {
        $board = Board::fromCards(new TaskCard(TaskId::TASK4, 'Compliance Review'))
            ->withStatus(TaskId::TASK4, TaskStatus::AWAITING_VALIDATION);

        $row = explode("\n", $this->render($board))[4];

        // Columns are TODO | DOING | AWAITING_VALIDATION | VALIDATED | DONE.
        $cells = explode('|', $row);
        self::assertSame('Compliance Review', trim($cells[3]));
        self::assertSame('', trim($cells[1]));
    }

    public function testALongTitleIsTruncatedToTheColumnWidth(): void
    {
        $board = Board::fromCards(new TaskCard(TaskId::TASK1, 'Compliance Review and ERP Load Preparation'));

        self::assertStringContainsString('Compliance Revie...', $this->render($board));
    }
}
