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
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 *
 * The parameter limit exists to push behavioural methods towards a DTO. This
 * class *is* that DTO: every parameter is one of its fields, promoted, and
 * bundling them into a further object would only add a layer to unwrap.
 */
final readonly class TaskCard
{
    public function __construct(
        public TaskId $id,
        public string $title,
        public TaskStatus $status = TaskStatus::TODO,
        public string $result = '',
        public bool $externalValidationRequired = false,
    ) {
    }

    public function withStatus(TaskStatus $status): self
    {
        return new self($this->id, $this->title, $status, $this->result, $this->externalValidationRequired);
    }

    public function withResult(string $result): self
    {
        return new self($this->id, $this->title, $this->status, $result, $this->externalValidationRequired);
    }

    /**
     * Where the card lands once its agent has finished.
     *
     * The whole Human-in-the-Loop cycle turns on this one branch: a card that
     * needs a human parks in AWAITING_VALIDATION so `getTasksByStatus()` can
     * find it and the board can report itself BLOCKED; every other card is
     * simply DONE. Keeping the rule on the card rather than in the node means
     * the board can be reasoned about without reading the workflow graph.
     */
    public function statusAfterWork(): TaskStatus
    {
        return $this->externalValidationRequired
            ? TaskStatus::AWAITING_VALIDATION
            : TaskStatus::DONE;
    }
}
