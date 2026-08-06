<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AggregateSeries;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\ImageFanOut;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\SeriesAggregated;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\PipelineStateBag;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * The join: every branch result collected, then one synthesis per series.
 *
 * The node accepts the {@see ImageFanOut} itself, which is how NeuronAI
 * expresses "run after all branches" — the executor fills the event's results in
 * and only then routes it here. Reading them back is the fan-in.
 *
 * Anything that is not an {@see ImageAnalysis} is dropped rather than trusted:
 * branch results arrive as `mixed`, and this is the boundary where that has to
 * stop.
 */
final class AggregateSeriesNode extends Node
{
    public function __construct(private readonly AggregateSeries $aggregateSeries)
    {
    }

    public function __invoke(ImageFanOut $event, WorkflowState $state): SeriesAggregated
    {
        $pipeline = PipelineStateBag::read($state)->withImageResults($this->imageResults($event));
        $pipeline = $pipeline->withSeriesResults(($this->aggregateSeries)($pipeline));
        PipelineStateBag::write($state, $pipeline);

        return new SeriesAggregated();
    }

    /** @return list<ImageAnalysis> in branch order, which is scan order */
    private function imageResults(ImageFanOut $event): array
    {
        $results = [];
        foreach ($event->getAllResults() as $result) {
            if ($result instanceof ImageAnalysis) {
                $results[] = $result;
            }
        }

        return $results;
    }
}
