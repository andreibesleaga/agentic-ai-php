<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The three specialisms a ticket can be routed to.
 *
 * A backed enum rather than string constants: it is the state machine of the
 * whole example, and `SupportDomain::tryFrom()` is exactly the validation the
 * TypeScript original got from its zod enum when the model answered with a
 * domain name.
 *
 * The *values* are the TypeScript original's, verbatim. `Triage` is also the
 * generalist that anything unclassifiable falls back to, which is why it is
 * listed first — `cases()` order decides keyword ties.
 */
enum SupportDomain: string
{
    case Billing = 'billing';
    case Technical = 'technical';
    case Triage = 'triage';

    /**
     * Where an unclassifiable message goes: the generalist, exactly as the
     * TypeScript graph's conditional edge defaults to its FAQ worker.
     */
    public static function default(): self
    {
        return self::Triage;
    }

    /**
     * The label the supervisor uses in its hand-off line ("Billing", not "billing").
     */
    public function label(): string
    {
        return ucfirst($this->value);
    }
}
