<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\EtlException;
use NeuronAI\Workflow\WorkflowState;

/**
 * The one place the Kanban board and NeuronAI's `WorkflowState` meet.
 *
 * `WorkflowState` is a string-keyed bag of `mixed`, so every read needs
 * narrowing before the board can be used. Doing that narrowing here — once —
 * keeps the nodes free of defensive casts and gives PHPStan a typed edge to work
 * from. The board goes in as a value object and comes back out as one, including
 * across an interrupt: NeuronAI serializes the whole state when it persists a
 * `WorkflowInterrupt`, which is exactly why the board is immutable data and not
 * a live service.
 */
final readonly class BoardState
{
    public const string KEY = 'board';

    public static function read(WorkflowState $state): Board
    {
        $board = $state->get(self::KEY);
        if (!$board instanceof Board) {
            throw new EtlException('The workflow state carries no Kanban board.');
        }

        return $board;
    }

    public static function write(WorkflowState $state, Board $board): void
    {
        $state->set(self::KEY, $board);
    }

    public static function initial(Board $board): WorkflowState
    {
        return new WorkflowState([self::KEY => $board]);
    }
}
