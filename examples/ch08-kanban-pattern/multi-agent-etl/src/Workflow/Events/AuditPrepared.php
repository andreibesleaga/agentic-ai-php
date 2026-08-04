<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Events;

use NeuronAI\Workflow\Events\Event;

/**
 * Emitted once card task4 has produced a payload and moved to AWAITING_VALIDATION.
 *
 * The events in this example are pure routing markers: they name an edge in the
 * graph and carry no data. The Kanban board in the workflow state is the single
 * source of truth for task results, so putting a copy on the event would create
 * a second place to keep in sync. NeuronAI routes on the event *type*, which is
 * all these need to be.
 */
final class AuditPrepared implements Event
{
}
