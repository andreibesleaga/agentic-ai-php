<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events;

use NeuronAI\Workflow\Events\Event;

/**
 * Emitted once every series has a summary.
 *
 * A pure routing marker: it names an edge in the graph and carries no data,
 * because the pipeline state in the workflow bag is the single source of truth
 * and a copy on the event would be a second thing to keep in sync. NeuronAI
 * routes on the event *type*, which is all this needs to be.
 */
final class SeriesAggregated implements Event
{
}
