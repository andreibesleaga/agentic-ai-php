<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

use function array_map;
use function count;
use function implode;
use function max;
use function mb_str_pad;
use function mb_strlen;
use function mb_substr;
use function str_repeat;

/**
 * The ASCII stand-in for KaibanJS' visual Kanban board.
 *
 * NeuronAI ships a `MermaidExporter` and a `ConsoleExporter`, but both draw the
 * *graph* (which node hands off to which), not the *board* (which card is in
 * which column right now). The chapter's visual is the board, so it stays
 * hand-written — a thin, side-effect-free presenter over the {@see Board} value
 * object that NeuronAI's `WorkflowState` carries.
 */
final readonly class BoardPresenter
{
    /** Exactly fits the longest column name, "AWAITING_VALIDATION". */
    private const int CARD_WIDTH = 19;

    private const string ELLIPSIS = '...';

    public function render(string $teamName, Board $board): string
    {
        $columns = [];
        $height = 1;
        foreach (TaskStatus::cases() as $status) {
            $columns[$status->value] = $board->getTasksByStatus($status);
            $height = max($height, count($columns[$status->value]));
        }

        $rule = $this->rule();
        $lines = $this->header($teamName, $board, $rule);

        for ($index = 0; $index < $height; $index++) {
            $lines[] = $this->row(array_map(
                fn (TaskStatus $status): string => $this->titleAt($columns[$status->value], $index),
                TaskStatus::cases()
            ));
        }
        $lines[] = $rule;

        return implode("\n", $lines);
    }

    /**
     * The four fixed lines above the cards: title, rule, column names, rule.
     *
     * @return list<string>
     */
    private function header(string $teamName, Board $board, string $rule): array
    {
        return [
            $teamName . ' [' . $board->workflowStatus->value . ']',
            $rule,
            $this->row(array_map(
                static fn (TaskStatus $status): string => $status->value,
                TaskStatus::cases()
            )),
            $rule,
        ];
    }

    private function rule(): string
    {
        $segments = array_fill(0, count(TaskStatus::cases()), str_repeat('-', self::CARD_WIDTH + 2));

        return '+' . implode('+', $segments) . '+';
    }

    /**
     * @param list<string> $cells
     */
    private function row(array $cells): string
    {
        return '| ' . implode(' | ', array_map($this->cell(...), $cells)) . ' |';
    }

    /** Pad or truncate one card to the fixed column width. */
    private function cell(string $text): string
    {
        if (mb_strlen($text) <= self::CARD_WIDTH) {
            // mb_str_pad() is PHP 8.3's multibyte-aware str_pad().
            return mb_str_pad($text, self::CARD_WIDTH);
        }

        return mb_substr($text, 0, self::CARD_WIDTH - mb_strlen(self::ELLIPSIS)) . self::ELLIPSIS;
    }

    /**
     * @param list<TaskCard> $cards
     */
    private function titleAt(array $cards, int $index): string
    {
        return $cards[$index]->title ?? '';
    }
}
