<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\MissingPipelineStateException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use NeuronAI\Workflow\WorkflowState;

/**
 * The one place the domain's {@see PipelineState} and NeuronAI's
 * `WorkflowState` meet.
 *
 * `WorkflowState` is a string-keyed bag of `mixed`, so every read needs
 * narrowing before the pipeline can use it. Doing that narrowing here — once —
 * keeps the nodes free of defensive casts, gives PHPStan a typed edge to work
 * from, and means nothing inside `Application/` ever sees a framework type.
 *
 * It matters more than it looks: NeuronAI deep-clones the whole state for each
 * parallel branch, so what goes in the bag has to be plain immutable data. A
 * live service in there would be silently copied per branch.
 */
final readonly class PipelineStateBag
{
    public const string KEY = 'pipeline';

    public static function read(WorkflowState $state): PipelineState
    {
        $pipeline = $state->get(self::KEY);
        if (!$pipeline instanceof PipelineState) {
            throw new MissingPipelineStateException('The workflow state carries no pipeline state.');
        }

        return $pipeline;
    }

    public static function write(WorkflowState $state, PipelineState $pipeline): void
    {
        $state->set(self::KEY, $pipeline);
    }

    public static function initial(PipelineState $pipeline): WorkflowState
    {
        return new WorkflowState([self::KEY => $pipeline]);
    }
}
