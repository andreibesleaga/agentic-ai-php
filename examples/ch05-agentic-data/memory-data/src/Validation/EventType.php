<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/** The four telemetry event kinds from §5.3's `AgentTelemetryEventSchema`. */
enum EventType: string
{
    case TaskStarted = 'TASK_STARTED';
    case ToolInvoked = 'TOOL_INVOKED';
    case TaskCompleted = 'TASK_COMPLETED';
    case TaskFailed = 'TASK_FAILED';

    /**
     * The legal wire values — for the rule table and the error messages.
     *
     * Derived from `cases()` rather than written out again, so adding a case
     * cannot leave the validators describing the old set.
     *
     * @return list<string>
     */
    public static function wireValues(): array
    {
        return array_column(self::cases(), 'value');
    }
}
