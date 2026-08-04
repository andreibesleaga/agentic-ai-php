<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The order store, as the domain sees it: two questions, no SQL, no Eloquent.
 *
 * The TypeScript version reaches its data through an MCP server (nine tools
 * over `better-sqlite3`, stdio transport). That is a Chapter 12 lesson, not a
 * Chapter 1 one, so this port keeps only the two operations the supervisor
 * topology actually needs.
 */
interface OrderRepository
{
    /**
     * Every order for a customer, oldest first.
     *
     * Sorting by (order date, id) rather than insertion order is what lets a
     * worker say "your most recent order" without reading a clock.
     *
     * @return list<Order>
     */
    public function forCustomer(CustomerId $customerId): array;

    public function find(int $orderId): ?Order;
}
