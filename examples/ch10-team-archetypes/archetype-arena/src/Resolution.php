<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * A resolved ticket plus which worker/role produced it (for the trace and
 * assertions). Mirrors TS `Resolution` (archetype.ts): `TicketResolution & {handledBy}`.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
 *   These 5 fields are `TicketResolution`'s 4 fields plus `handledBy` -- a
 *   flat, 1:1 mirror of the TS `Resolution` type. Nesting `TicketResolution`
 *   as a sub-object instead of inlining its fields would invent structure
 *   the TS original doesn't have.
 */
final class Resolution
{
    public function __construct(
        public readonly string $ticketId,
        public readonly string $category,
        public readonly int $priority,
        public readonly string $draftReply,
        public readonly string $handledBy,
    ) {
    }

    public static function fromTicketResolution(TicketResolution $resolution, string $handledBy): self
    {
        return new self(
            $resolution->ticketId,
            $resolution->category,
            $resolution->priority,
            $resolution->draftReply,
            $handledBy,
        );
    }
}
