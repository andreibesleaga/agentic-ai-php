<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Tasks;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;

/**
 * A KaibanJS `Task` declaration: the static half of a card.
 *
 * The card ({@see TaskCard}) is the mutable half and lives on the board inside
 * the workflow state; this is the immutable half — title, prompt, expected
 * output — and lives with the code. Splitting them keeps the serialized workflow
 * state small and keeps the prompts (which the book prints verbatim) in one
 * readable place.
 */
final readonly class TaskDefinition
{
    public function __construct(
        public TaskId $id,
        public string $title,
        public string $description,
        public string $expectedOutput,
    ) {
    }

    public function toCard(): TaskCard
    {
        return new TaskCard(id: $this->id, title: $this->title);
    }
}
