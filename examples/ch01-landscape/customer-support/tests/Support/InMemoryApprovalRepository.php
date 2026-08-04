<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Support\Approval;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\ApprovalState;

final class InMemoryApprovalRepository implements ApprovalRepository
{
    /** @var array<int, Approval> */
    private array $rows = [];

    private int $nextId = 1;

    public function save(Approval $approval): Approval
    {
        $id = $approval->id ?? $this->nextId++;

        $stored = new Approval(
            $id,
            $approval->customerId,
            $approval->orderId,
            $approval->amountCents,
            $approval->reason,
            $approval->state,
            $approval->requestedAt,
            $approval->decidedAt,
        );

        $this->rows[$id] = $stored;

        return $stored;
    }

    public function find(int $id): ?Approval
    {
        return $this->rows[$id] ?? null;
    }

    public function pending(): array
    {
        $pending = array_filter(
            $this->rows,
            static fn (Approval $a): bool => $a->state === ApprovalState::Pending,
        );

        ksort($pending);

        return array_values($pending);
    }
}
