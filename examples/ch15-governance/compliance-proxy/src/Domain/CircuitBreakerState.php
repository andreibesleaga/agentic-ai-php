<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The breaker's two states.
 *
 * The TypeScript original tracks this as a bare `opened` boolean. A backed enum
 * is the PHP 8.1+ spelling of a state machine (Appendix E.2) and it makes the
 * one transition rule — "open while the failures inside the window reach the
 * threshold" — readable at the call site.
 *
 * There is deliberately no half-open state: this breaker recovers by letting
 * old failures age out of the window, so there is no timer to reason about.
 */
enum CircuitBreakerState: string
{
    case Closed = 'closed';
    case Open = 'open';

    public function isOpen(): bool
    {
        return $this === self::Open;
    }
}
