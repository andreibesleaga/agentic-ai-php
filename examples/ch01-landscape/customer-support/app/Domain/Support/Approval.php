<?php

declare(strict_types=1);

namespace App\Domain\Support;

use DateTimeImmutable;

/**
 * A refund waiting for a person.
 *
 * laravel/ai 0.10 does have a first-party tool-approval primitive
 * (`Contracts\Approvable`, `Approvals\Decisions`), but it pauses and resumes a
 * *provider* run — it cannot exist without a live model call, and it does not
 * survive the process. A manager approving a refund tomorrow morning needs a
 * row, so this is hand-rolled, exactly as the TypeScript original hand-rolls it.
 *
 * Immutable: `decide()` returns a new instance rather than mutating, so a
 * rejected approval can never be silently re-approved by an aliased reference.
 */
final readonly class Approval
{
    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — this is the approval row as
     * stored, one field per column, as in the TypeScript original; grouping columns into
     * sub-objects would change the record the chapter walks through and buy nothing.
     */
    public function __construct(
        public ?int $id,
        public CustomerId $customerId,
        public int $orderId,
        public int $amountCents,
        public string $reason,
        public ApprovalState $state,
        public DateTimeImmutable $requestedAt,
        public ?DateTimeImmutable $decidedAt = null,
    ) {
    }

    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — the named constructor takes
     * exactly the facts a worker knows when it asks for a decision; the state and
     * timestamps it fills in itself.
     */
    public static function pending(
        CustomerId $customerId,
        int $orderId,
        int $amountCents,
        string $reason,
        DateTimeImmutable $requestedAt,
    ): self {
        return new self(
            null,
            $customerId,
            $orderId,
            $amountCents,
            $reason,
            ApprovalState::Pending,
            $requestedAt,
        );
    }

    /**
     * Approve or reject. Only a pending approval may be decided.
     *
     * @throws ApprovalAlreadyDecided
     */
    public function decide(ApprovalState $state, DateTimeImmutable $decidedAt): self
    {
        if ($this->state !== ApprovalState::Pending) {
            throw ApprovalAlreadyDecided::for($this->id, $this->state);
        }

        if ($state === ApprovalState::Pending) {
            throw ApprovalAlreadyDecided::for($this->id, $state);
        }

        return new self(
            $this->id,
            $this->customerId,
            $this->orderId,
            $this->amountCents,
            $this->reason,
            $state,
            $this->requestedAt,
            $decidedAt,
        );
    }

    public function formattedAmount(): string
    {
        return Order::formatCents($this->amountCents);
    }
}
