<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\AnalyzeImageEvent;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\ImageFanOut;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\PipelineStateBag;
use NeuronAI\Workflow\Events\StartEvent;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * The fork: one branch per image, across every series.
 *
 * Branch ids are positional (`image-0`, `image-1`, …) rather than paths. That
 * keeps them unique whatever the caller passes in, and it fixes the order the
 * executor stores results in — which is what makes the fan-in deterministic and
 * the reports reproducible.
 *
 * With no images at all the fan-out is empty, and the workflow still routes
 * straight on to aggregation rather than terminating early: an input tree that
 * produced nothing must still produce a report saying so.
 *
 * `$event` is not dead weight: its *type* is how the edge into this node is
 * declared, so the parameter must be named even though the body never reads it.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class FanOutImagesNode extends Node
{
    public function __invoke(StartEvent $event, WorkflowState $state): ImageFanOut
    {
        $branches = [];
        foreach ($this->imageRefs($state) as $index => $image) {
            $branches['image-' . $index] = new AnalyzeImageEvent($image);
        }

        return new ImageFanOut($branches);
    }

    /** @return list<ImageRef> */
    private function imageRefs(WorkflowState $state): array
    {
        $refs = [];
        foreach (PipelineStateBag::read($state)->series as $series) {
            $refs = [...$refs, ...$series->imageRefs()];
        }

        return $refs;
    }
}
