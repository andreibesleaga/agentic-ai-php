<?php

declare(strict_types=1);

namespace App\Infrastructure\Eloquent;

use App\Domain\Support\CustomerId;
use App\Domain\Support\Order;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\OrderStatus;
use App\Models\Order as OrderRecord;

/**
 * The only place in the application that knows the `orders` table exists.
 *
 * The ordering — `(order_date, id)` — is not incidental. It is what lets a
 * worker say "your most recent order" as the last element of the list without
 * ever reading a clock, which is what keeps the end-to-end test deterministic.
 */
final readonly class EloquentOrderRepository implements OrderRepository
{
    public function forCustomer(CustomerId $customerId): array
    {
        $records = OrderRecord::query()
            ->where('client_id', $customerId->value)
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();

        return array_values($records->map($this->toEntity(...))->all());
    }

    public function find(int $orderId): ?Order
    {
        $record = OrderRecord::query()->find($orderId);

        return $record instanceof OrderRecord ? $this->toEntity($record) : null;
    }

    private function toEntity(OrderRecord $record): Order
    {
        return new Order(
            $record->id,
            CustomerId::fromString($record->client_id),
            $record->sku,
            $record->product_name,
            $record->order_date,
            $record->amount_cents,
            OrderStatus::from($record->status),
        );
    }
}
