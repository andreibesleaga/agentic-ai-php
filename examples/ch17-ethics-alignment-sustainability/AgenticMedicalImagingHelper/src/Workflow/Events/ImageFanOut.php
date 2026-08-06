<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events;

use NeuronAI\Workflow\Events\ParallelEvent;

/**
 * The fan-out **and** the fan-in, in one object.
 *
 * NeuronAI's executor takes the branches off this event, runs each to its
 * `StopEvent`, stores every branch's result back onto the same instance, and
 * only then routes the event onward to whichever node accepts its type. So the
 * join is not a separate mechanism to build: it is the ordinary event→node edge,
 * arriving after every branch has landed.
 *
 * That is the same shape as LangGraph's append-reducer fan-in, and the same
 * shape as `Promise.all` in the TypeScript original — expressed in the one
 * primitive each ecosystem actually has.
 */
final class ImageFanOut extends ParallelEvent
{
}
