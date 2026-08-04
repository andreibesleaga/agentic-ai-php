<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

use AgenticAi\Ch08\MultiAgentEtl\EtlException;

use function array_filter;
use function array_key_last;
use function array_values;
use function count;

/**
 * The Kanban board: four cards, five columns, one workflow status.
 *
 * This class is the part of Chapter 8 that NeuronAI does *not* give us. Its
 * Workflow module owns execution — nodes, events, interrupt/resume — but it has
 * no notion of a task, a column, or a card moving between them. So the board is
 * hand-written and lives inside `WorkflowState` as a plain value object, and the
 * framework carries it from node to node (and across an interrupt) for free.
 *
 * Immutable throughout: `withResult()` and friends return a new board. Nodes read
 * the board out of the state, transform it, and write it back — which means a
 * node can never leave a half-updated board behind if it throws.
 */
final readonly class Board
{
    /**
     * @param array<string, TaskCard> $cards keyed by {@see TaskId::value}, in board order
     */
    private function __construct(
        private array $cards,
        public WorkflowStatus $workflowStatus,
    ) {
    }

    /**
     * Named constructor: the board as it looks before anything has run — every
     * card in TODO, the workflow RUNNING.
     */
    public static function fromCards(TaskCard ...$cards): self
    {
        $keyed = [];
        foreach ($cards as $card) {
            $keyed[$card->id->value] = $card;
        }

        return new self($keyed, WorkflowStatus::RUNNING);
    }

    /**
     * @return list<TaskCard>
     */
    public function cards(): array
    {
        return array_values($this->cards);
    }

    public function card(TaskId $id): TaskCard
    {
        return $this->cards[$id->value]
            ?? throw new EtlException("No task with id '{$id->value}' on this board.");
    }

    /**
     * All cards currently sitting in one column — the port of KaibanJS'
     * `team.getTasksByStatus('AWAITING_VALIDATION')`, which is how the TypeScript
     * original finds the card that is holding the pipeline up.
     *
     * @return list<TaskCard>
     */
    public function getTasksByStatus(TaskStatus $status): array
    {
        return array_values(
            array_filter($this->cards, static fn (TaskCard $card): bool => $card->status === $status)
        );
    }

    /**
     * The results of every finished card, keyed by task id — the lookup table
     * `{taskResult:taskN}` interpolation resolves against.
     *
     * @return array<string, string>
     */
    public function results(): array
    {
        $results = [];
        foreach ($this->cards as $key => $card) {
            if ($card->status === TaskStatus::DONE) {
                $results[$key] = $card->result;
            }
        }

        return $results;
    }

    /**
     * The final database payload. KaibanJS returns `output.result`, which is the
     * result of the LAST task on the team; this is the same rule.
     */
    public function payload(): string
    {
        $last = array_key_last($this->cards);

        return $last === null ? '' : $this->cards[$last]->result;
    }

    /**
     * The board picking up where the human left off.
     *
     * Every card the human released moves VALIDATED → DONE, and the workflow is
     * FINISHED once nothing is left outside the DONE column — otherwise a card is
     * still parked and the board is still BLOCKED. In KaibanJS this happens
     * inside `Team.start()` when it resumes; here it is the runner's last act.
     */
    public function resume(): self
    {
        $board = $this;
        foreach ($this->getTasksByStatus(TaskStatus::VALIDATED) as $card) {
            $board = $board->withStatus($card->id, TaskStatus::DONE);
        }

        $finished = count($board->getTasksByStatus(TaskStatus::DONE)) === count($this->cards);

        return $board->withWorkflowStatus($finished ? WorkflowStatus::FINISHED : WorkflowStatus::BLOCKED);
    }

    public function withStatus(TaskId $id, TaskStatus $status): self
    {
        return $this->withCard($this->card($id)->withStatus($status));
    }

    public function withResult(TaskId $id, string $result): self
    {
        return $this->withCard($this->card($id)->withResult($result));
    }

    public function withWorkflowStatus(WorkflowStatus $status): self
    {
        return new self($this->cards, $status);
    }

    private function withCard(TaskCard $card): self
    {
        $cards = $this->cards;
        $cards[$card->id->value] = $card;

        return new self($cards, $this->workflowStatus);
    }
}
