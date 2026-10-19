<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Support\CustomerId;
use App\Domain\Support\Order;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\OrderStatus;

/**
 * The order store as a plain array, for the unit tier: the workers can be
 * exercised without a database, a migration or a container.
 */
final class InMemoryOrderRepository implements OrderRepository
{
    /** @var list<Order> */
    private array $orders;

    public function __construct(Order ...$orders)
    {
        $this->orders = array_values($orders);
    }

    public static function withSampleOrders(): self
    {
        return new self(
            self::order(1, 'CLT-001', 'LAP-PRO-15', 'ProBook Laptop 15"', '2025-01-15', 129999),
            self::order(2, 'CLT-001', 'ACC-KBRD', 'Wireless Keyboard', '2025-03-20', 14999),
            self::order(16, 'CLT-002', 'ACC-CASE-P', 'Phone Case Pro', '2025-10-05', 3999, OrderStatus::Returned),
        );
    }

    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — a test-fixture builder whose
     * arguments are one sample order's columns, read in a single line per order; an options
     * object would make the fixture table harder to read.
     */
    public static function order(
        int $id,
        string $customerId,
        string $sku,
        string $productName,
        string $orderDate,
        int $amountCents,
        OrderStatus $status = OrderStatus::Delivered,
    ): Order {
        return new Order($id, CustomerId::fromString($customerId), $sku, $productName, $orderDate, $amountCents, $status);
    }

    public function forCustomer(CustomerId $customerId): array
    {
        $found = array_values(array_filter(
            $this->orders,
            static fn (Order $order): bool => $order->customerId->equals($customerId),
        ));

        usort($found, static fn (Order $a, Order $b): int => [$a->orderDate, $a->id] <=> [$b->orderDate, $b->id]);

        return $found;
    }

    public function find(int $orderId): ?Order
    {
        foreach ($this->orders as $order) {
            if ($order->id === $orderId) {
                return $order;
            }
        }

        return null;
    }
}
