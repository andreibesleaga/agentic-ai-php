<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * One inbound customer turn: who is asking, and what they said.
 *
 * The unit of work the supervisor routes. It has no id and is never persisted —
 * the TypeScript original's ticket lives only for the length of one chat turn,
 * and inventing a `tickets` table here would be a layer that earns nothing.
 */
final readonly class Ticket
{
    public function __construct(
        public CustomerId $customerId,
        public string $message,
    ) {
    }

    public static function from(string $customerId, string $message): self
    {
        return new self(CustomerId::fromString($customerId), trim($message));
    }

    /**
     * The message lower-cased, which is the only form the keyword router reads.
     */
    public function normalisedMessage(): string
    {
        return mb_strtolower($this->message);
    }
}
