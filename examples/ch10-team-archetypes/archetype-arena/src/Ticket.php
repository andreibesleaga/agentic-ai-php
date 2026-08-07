<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/** One support ticket in the shared workload. Mirrors TS `Ticket` (tickets.ts). */
final readonly class Ticket
{
    public function __construct(
        public string $id,
        public string $text,
    ) {
    }
}
