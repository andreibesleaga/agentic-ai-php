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
     * back to the model on retry (see `Agent::ask()`). Every field is read by
     * a small typed reader below so the constructor never sees `mixed` — the
     * reader collects an error instead of narrowing when a field is bad, so
     * every problem in the payload is reported at once (mirrors zod's
     * multi-error behaviour), not just the first.
     */
    public static function fromArray(mixed $data): self
    {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('(root): expected a JSON object');
        }

        $errors = [];
        $ticketId = self::readTicketId($data, $errors);
        $category = self::readCategory($data, $errors);
        $priority = self::readPriority($data, $errors);
        $draftReply = self::readDraftReply($data, $errors);

        if ($errors !== []) {
            throw new \InvalidArgumentException('JSON did not match the required schema: ' . implode('; ', $errors));
        }

        return new self($ticketId, $category, $priority, $draftReply);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $errors
     */
    private static function readTicketId(array $data, array &$errors): string
    {
        $ticketId = $data['ticketId'] ?? null;
        if (!is_string($ticketId) || $ticketId === '') {
            $errors[] = 'ticketId: expected a non-empty string';

            return '';
        }

        return $ticketId;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $errors
     */
    private static function readCategory(array $data, array &$errors): string
    {
        $category = $data['category'] ?? null;
        if (!in_array($category, Tickets::CATEGORIES, true)) {
            $errors[] = 'category: expected one of ' . implode(', ', Tickets::CATEGORIES);

            return '';
        }

        return $category;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $errors
     */
    private static function readPriority(array $data, array &$errors): int
    {
        $priority = $data['priority'] ?? null;
        // Live models occasionally stringify numbers ("2") — coerce digit-strings.
        if (is_string($priority) && preg_match('/^\d+$/', trim($priority)) === 1) {
            $priority = (int) trim($priority);
        }
        if (!in_array($priority, [1, 2, 3], true)) {
            $errors[] = 'priority: expected one of 1, 2, 3';

            return 0;
        }

        return $priority;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $errors
     */
    private static function readDraftReply(array $data, array &$errors): string
    {
        $draftReply = $data['draftReply'] ?? null;
        if (!is_string($draftReply) || $draftReply === '') {
            $errors[] = 'draftReply: expected a non-empty string';

            return '';
        }

        return $draftReply;
    }
}
