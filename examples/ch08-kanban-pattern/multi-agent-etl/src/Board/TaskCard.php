<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

/**
 * One card on the board: what a KaibanJS `Task` looks like once you strip out
 * everything the framework owns (the prompt, the agent, the LLM config) and keep
 * only what the *board* needs to draw a column and what the next task needs to
 * quote.
 *
 * Immutable: every transition returns a new card. That matters here because the
 * whole board is stored inside NeuronAI's `WorkflowState`, which is deep-cloned
 * for parallel branches and serialized whole when a workflow interrupts — a
 * value object survives both without surprises.
 */
final readonly class TaskCard
{
    public function __construct(
        public TaskId $id,
        public string $title,
        public TaskStatus $status = TaskStatus::TODO,
        public string $result = '',
    ) {
    }

    public function withStatus(TaskStatus $status): self
    {
        return new self($this->id, $this->title, $status, $this->result);
    }

    public function withResult(string $result): self
    {
        return new self($this->id, $this->title, $this->status, $result);
    }
}
