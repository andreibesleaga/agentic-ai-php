<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * An immutable snapshot of one run's metrics. Mirrors TS `Metrics` (metrics.ts).
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 *   These 9 fields are a flat, 1:1 mirror of the TS `Metrics` interface
 *   (metrics.ts) -- not a design choice made here. Nesting them into sub-DTOs
 *   (e.g. a TokenUsage/CallCounts split) would invent structure the TS
 *   original doesn't have, which the porting brief forbids.
 */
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
