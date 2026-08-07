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
final readonly class Metrics
{
    public function __construct(
        public string $archetype,
        public float $wallMs,
        public int $llmCalls,
        public int $coordCalls,
        /** llmCalls - coordCalls: calls that produced a candidate draftReply. */
        public int $resolveCalls,
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
        public int $ticketsResolved,
    ) {
    }
}
