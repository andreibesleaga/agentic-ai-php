<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/** The shape every archetype run returns. Mirrors TS `ArchetypeResult` (archetype.ts). */
final readonly class ArchetypeResult
{
    /**
     * @param list<Resolution> $resolutions
     * @param list<string> $unclaimed Ticket ids left unresolved (only the
     *   blackboard hard-stop produces these).
     */
    public function __construct(
        public string $name,
        public array $resolutions,
        public array $unclaimed,
        public Metrics $metrics,
    ) {
    }
}
