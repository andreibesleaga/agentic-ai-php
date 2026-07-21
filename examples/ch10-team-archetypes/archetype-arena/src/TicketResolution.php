<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The contract every archetype must produce for every ticket it resolves.
 * `{ticketId, category, priority, draftReply}`. Mirrors the TS zod schema
 * `TicketResolution` (tickets.ts); validated here by a hand-written function
 * instead of zod (§C.0/§C.4 — "manual validator" is the documented PHP
 * simplification for the zod boundary).
 */
final class TicketResolution
{
    public function __construct(
        public readonly string $ticketId,
        public readonly string $category,
        public readonly int $priority,
        public readonly string $draftReply,
    ) {
    }

    /**
     * Validates a decoded JSON value against the schema above. Throws
     * `InvalidArgumentException` with a message suitable for feeding straight
     * back to the model on retry (see `Agent::ask()`).
     */
    public static function fromArray(mixed $data): self
    {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('(root): expected a JSON object');
        }

        $errors = [];

        $ticketId = $data['ticketId'] ?? null;
        if (!is_string($ticketId) || $ticketId === '') {
            $errors[] = 'ticketId: expected a non-empty string';
        }

        $category = $data['category'] ?? null;
        if (!in_array($category, Tickets::CATEGORIES, true)) {
            $errors[] = 'category: expected one of ' . implode(', ', Tickets::CATEGORIES);
        }

        $priority = $data['priority'] ?? null;
        // Live models occasionally stringify numbers ("2") — coerce digit-strings.
        if (is_string($priority) && preg_match('/^\d+$/', trim($priority)) === 1) {
            $priority = (int) trim($priority);
        }
        if (!in_array($priority, [1, 2, 3], true)) {
            $errors[] = 'priority: expected one of 1, 2, 3';
        }

        $draftReply = $data['draftReply'] ?? null;
        if (!is_string($draftReply) || $draftReply === '') {
            $errors[] = 'draftReply: expected a non-empty string';
        }

        if ($errors !== []) {
            throw new \InvalidArgumentException('JSON did not match the required schema: ' . implode('; ', $errors));
        }

        /** @var string $ticketId @var string $category @var int $priority @var string $draftReply */
        return new self($ticketId, $category, $priority, $draftReply);
    }
}
