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
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 *
 * The parameter limit exists to push behavioural methods towards a DTO. This
 * class *is* that DTO: every parameter is one of its fields, promoted, and
 * bundling them into a further object would only add a layer to unwrap.
 */
final readonly class TaskDefinition
{
    public function __construct(
        public TaskId $id,
        public string $title,
        public string $description,
        public string $expectedOutput,
        /**
         * KaibanJS' `externalValidationRequired`, kept under the original name.
         *
         * Only task 4 sets it. When it is true the card parks in
         * AWAITING_VALIDATION once its agent has run, instead of going straight
         * to DONE — which is what makes the board block and wait for a human.
         */
        public bool $externalValidationRequired = false,
    ) {
    }

    public function toCard(): TaskCard
    {
        return new TaskCard(
            id: $this->id,
            title: $this->title,
            externalValidationRequired: $this->externalValidationRequired,
        );
    }
}
