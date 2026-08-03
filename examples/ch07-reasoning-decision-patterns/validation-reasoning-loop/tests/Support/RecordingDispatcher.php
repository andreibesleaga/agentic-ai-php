<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\MockTools;
use AgenticAi\Ch07\ValidationReasoningLoop\Step;
use AgenticAi\Ch07\ValidationReasoningLoop\ToolDispatcher;

/**
 * Wraps the real toolset and records the order in which tools fired.
 *
 * This is what turns acceptance criterion (a) — "every plan passes the
 * validator before any tool fires" — into something provable: if a rejected
 * plan's tools ever ran, they would show up here.
 */
final class RecordingDispatcher implements ToolDispatcher
{
    /** @var list<string> */
    public array $dispatched = [];

    public function __construct(private readonly MockTools $tools = new MockTools())
    {
    }

    public function dispatch(Step $step): mixed
    {
        $this->dispatched[] = $step->tool;

        return $this->tools->dispatch($step);
    }
}
