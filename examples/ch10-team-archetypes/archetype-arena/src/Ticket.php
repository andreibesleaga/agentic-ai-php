<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/** One support ticket in the shared workload. Mirrors TS `Ticket` (tickets.ts). */
final class Ticket
{
    public function __construct(
        public readonly string $id,
        public readonly string $text,
    ) {
    }
}
