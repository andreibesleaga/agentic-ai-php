<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use NeuronAI\Workflow\Events\Event;

/**
 * The payload of one branch: a single image, not the whole pipeline state.
 *
 * This is the PHP equivalent of LangGraph's `Send("analyze_image", task)` — the
 * branch is started with its own tiny payload, which is what keeps the fan-out
 * from copying the accumulated results N times.
 */
final readonly class AnalyzeImageEvent implements Event
{
    public function __construct(public ImageRef $image)
    {
    }
}
