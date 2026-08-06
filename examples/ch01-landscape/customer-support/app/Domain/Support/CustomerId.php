<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The customer's identifier — "CLT-001" and friends.
 *
 * Deliberately a value object and not a `Customer` entity: the seed data the
 * TypeScript original ships carries no customer attribute other than this id,
 * so an entity would be a one-field ceremony (Appendix E.0). If a real customer
 * record ever appears, this is the type that grows into its identity.
 */
final readonly class CustomerId implements \Stringable
{
    private const string PATTERN = '/^CLT-\d{3}$/';

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $trimmed = trim($value);

        if (preg_match(self::PATTERN, $trimmed) !== 1) {
            throw InvalidCustomerId::for($value);
        }

        return new self($trimmed);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
