<?php

declare(strict_types=1);

namespace App\Infrastructure\Eloquent;

use App\Domain\Support\Approval;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\ApprovalState;
use App\Domain\Support\CustomerId;
use App\Models\Approval as ApprovalRecord;
use DateTimeImmutable;

/**
 * The approval store. Timestamps are written as ISO-8601 strings from the value
 * the domain entity already carries — Eloquent is never allowed to stamp a row
 * with `now()`, because a test must be able to assert the exact instant.
 */
final readonly class EloquentApprovalRepository implements ApprovalRepository
{
    private const string TIMESTAMP_FORMAT = DateTimeImmutable::ATOM;

    public function save(Approval $approval): Approval
    {
        $record = $approval->id === null
            ? new ApprovalRecord()
            : ApprovalRecord::query()->findOrFail($approval->id);

        $record->fill([
            'client_id' => $approval->customerId->value,
            'order_id' => $approval->orderId,
            'amount_cents' => $approval->amountCents,
            'reason' => $approval->reason,
            'state' => $approval->state->value,
            'requested_at' => $approval->requestedAt->format(self::TIMESTAMP_FORMAT),
            'decided_at' => $approval->decidedAt?->format(self::TIMESTAMP_FORMAT),
        ]);

        $record->save();

        return $this->toEntity($record);
    }

    public function find(int $id): ?Approval
    {
        $record = ApprovalRecord::query()->find($id);

        return $record instanceof ApprovalRecord ? $this->toEntity($record) : null;
    }

    public function pending(): array
    {
        $records = ApprovalRecord::query()
            ->where('state', ApprovalState::Pending->value)
            ->orderBy('id')
            ->get();

        return array_values($records->map($this->toEntity(...))->all());
    }

    private function toEntity(ApprovalRecord $record): Approval
    {
        return new Approval(
            $record->id,
            CustomerId::fromString($record->client_id),
            $record->order_id,
            $record->amount_cents,
            $record->reason,
            ApprovalState::from($record->state),
            new DateTimeImmutable($record->requested_at),
            $record->decided_at === null ? null : new DateTimeImmutable($record->decided_at),
        );
    }
}
