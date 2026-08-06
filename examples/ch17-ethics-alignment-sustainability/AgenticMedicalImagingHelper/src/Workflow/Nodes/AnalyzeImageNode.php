<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeImage;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\AnalyzeImageEvent;
use NeuronAI\Workflow\Events\StopEvent;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * One branch: analyse one image and stop.
 *
 * The `StopEvent` ends *this branch*, not the workflow — its result is what the
 * executor stores back on the {@see \AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\ImageFanOut}
 * for the join node to read. The branch writes nothing to the shared state,
 * which is deliberate: NeuronAI hands each branch a deep clone, so a write here
 * would be silently discarded.
 *
 * `$state` is unread for the same reason — the branch's whole input is on the
 * event.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class AnalyzeImageNode extends Node
{
    public function __construct(private readonly AnalyzeImage $analyzeImage)
    {
    }

    public function __invoke(AnalyzeImageEvent $event, WorkflowState $state): StopEvent
    {
        return new StopEvent(($this->analyzeImage)($event->image));
    }
}
