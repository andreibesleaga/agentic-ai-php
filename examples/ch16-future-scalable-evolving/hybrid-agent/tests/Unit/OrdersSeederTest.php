<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Unit;

use AgenticAi\Ch16\HybridAgent\OrdersRepository;
use AgenticAi\Ch16\HybridAgent\OrdersSeeder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The seeder and the one query, against a real in-memory SQLite database — no
 * files, no server, no protocol.
 *
 * The `2026-01-01` base date is the interesting assertion: the seeded rows must
 * be byte-identical on every machine and every run, which they cannot be if the
 * seeder reads a clock.
 */
final class OrdersSeederTest extends TestCase
{
    #[Test]
    public function it_seeds_fifty_orders_once_and_then_does_nothing(): void
    {
        $pdo = $this->database();
        $seeder = new OrdersSeeder($pdo);

        self::assertSame(OrdersSeeder::ORDER_COUNT, $seeder->seedIfEmpty());
        self::assertSame(0, $seeder->seedIfEmpty(), 'seeding is idempotent');
        self::assertSame(OrdersSeeder::ORDER_COUNT, (int) $pdo->query('SELECT COUNT(*) FROM orders')?->fetchColumn());
    }

    #[Test]
    public function every_row_is_a_pure_function_of_its_index(): void
    {
        self::assertSame(
            [
                'id' => 'ord-0000',
                'customerId' => OrdersSeeder::DEMO_CUSTOMER_ID,
                'status' => 'pending',
                'total' => 10.0,
                'createdAt' => '2026-01-01T00:00:00+00:00',
            ],
            OrdersSeeder::syntheticOrder(0),
        );

        self::assertSame(
            [
                'id' => 'ord-0007',
                'customerId' => '00000000-0000-0000-0000-000000000002',
                'status' => 'refunded',
                'total' => 19.59,
                'createdAt' => '2026-01-08T00:00:00+00:00',
            ],
            OrdersSeeder::syntheticOrder(7),
        );
    }

    #[Test]
    public function the_demo_customer_owns_every_third_order(): void
    {
        $pdo = $this->database();
        (new OrdersSeeder($pdo))->seedIfEmpty();

        $rows = (new OrdersRepository($pdo))->ordersFor(OrdersSeeder::DEMO_CUSTOMER_ID, OrdersSeeder::ORDER_COUNT);

        self::assertCount((int) ceil(OrdersSeeder::ORDER_COUNT / 3), $rows);
        self::assertSame('ord-0000', $rows[0]['id']);
        self::assertSame('ord-0003', $rows[1]['id']);
    }

    #[Test]
    public function the_query_projects_three_columns_and_honours_the_limit(): void
    {
        $pdo = $this->database();
        (new OrdersSeeder($pdo))->seedIfEmpty();

        $rows = (new OrdersRepository($pdo))->ordersFor(OrdersSeeder::DEMO_CUSTOMER_ID, 3);

        self::assertCount(3, $rows);
        // `customer_id` and `created_at` exist in the table and never reach the
        // model — the projection is a server-side decision, not a client one.
        self::assertSame(['id', 'status', 'total'], array_keys($rows[0]));
        self::assertSame(10.0, $rows[0]['total']);
    }

    #[Test]
    public function an_unknown_customer_returns_no_rows(): void
    {
        $pdo = $this->database();
        (new OrdersSeeder($pdo))->seedIfEmpty();

        self::assertSame([], (new OrdersRepository($pdo))->ordersFor('ffffffff-ffff-ffff-ffff-ffffffffffff', 5));
    }

    private function database(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }
}
