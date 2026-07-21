<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/** An immutable snapshot of one run's metrics. Mirrors TS `Metrics` (metrics.ts). */
final class Metrics
{
    public function __construct(
        public readonly string $archetype,
        public readonly float $wallMs,
        public readonly int $llmCalls,
        public readonly int $coordCalls,
        /** llmCalls - coordCalls: calls that produced a candidate draftReply. */
        public readonly int $resolveCalls,
        public readonly int $promptTokens,
        public readonly int $completionTokens,
        public readonly int $totalTokens,
        public readonly int $ticketsResolved,
    ) {
    }
}
