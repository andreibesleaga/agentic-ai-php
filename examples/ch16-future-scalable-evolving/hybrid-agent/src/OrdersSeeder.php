<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Seeds the MCP server's SQLite database with 50 synthetic orders — the port of
 * the TypeScript `mcp-server/seed.ts`.
 *
 * Idempotent: re-running is a no-op once the table has rows, so the server can
 * call it on every boot without a migration story.
 *
 * Every row is a pure function of its index — including `created_at`, which
 * counts days from a **fixed** 2026-01-01 rather than from "today". The seeded
 * database has to be byte-identical on every machine and every run, or the
 * tests stop being assertions and start being weather reports.
 *
 * `bun:sqlite` in TypeScript, stdlib `sqlite3` in Python, **PDO SQLite** here:
 * three built-ins, nothing to compile in any of them.
 */
final readonly class OrdersSeeder
{
    public const string DB_FILENAME = 'local.db';

    public const int ORDER_COUNT = 50;

    /** One of the three seeded UUIDs; the CLI's default goal and the offline plan use it. */
    public const string DEMO_CUSTOMER_ID = '00000000-0000-0000-0000-000000000001';

    private const array FIXED_CUSTOMERS = [
        self::DEMO_CUSTOMER_ID,
        '00000000-0000-0000-0000-000000000002',
        '00000000-0000-0000-0000-000000000003',
    ];

    private const array STATUSES = ['pending', 'shipped', 'delivered', 'refunded'];

    private const string FIRST_ORDER_DATE = '2026-01-01T00:00:00+00:00';

    private const string CREATE_TABLE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS orders (
            id TEXT PRIMARY KEY,
            customer_id TEXT NOT NULL,
            status TEXT NOT NULL,
            total REAL NOT NULL,
            created_at TEXT NOT NULL
        )
        SQL;

    private const string INSERT_ORDER =
        'INSERT INTO orders (id, customer_id, status, total, created_at) VALUES (?, ?, ?, ?, ?)';

    public function __construct(private \PDO $pdo)
    {
    }

    /** Create the table and fill it once. Returns the number of rows inserted. */
    public function seedIfEmpty(): int
    {
        $this->pdo->exec(self::CREATE_TABLE);

        $existing = $this->pdo->query('SELECT COUNT(*) FROM orders');
        if ($existing !== false && (int) $existing->fetchColumn() > 0) {
            return 0;
        }

        $insert = $this->pdo->prepare(self::INSERT_ORDER);
        $this->pdo->beginTransaction();
        for ($index = 0; $index < self::ORDER_COUNT; ++$index) {
            $insert->execute(array_values(self::syntheticOrder($index)));
        }
        $this->pdo->commit();

        return self::ORDER_COUNT;
    }

    /**
     * The i-th synthetic order — a pure function of its index.
     *
     * @return array{id: string, customerId: string, status: string, total: float, createdAt: string}
     */
    public static function syntheticOrder(int $index): array
    {
        $first = new \DateTimeImmutable(self::FIRST_ORDER_DATE);

        return [
            'id' => sprintf('ord-%04d', $index),
            'customerId' => self::FIXED_CUSTOMERS[$index % count(self::FIXED_CUSTOMERS)],
            'status' => self::STATUSES[$index % count(self::STATUSES)],
            'total' => round(10 + $index * 1.37, 2),
            'createdAt' => $first->add(new \DateInterval("P{$index}D"))->format(\DateTimeInterface::ATOM),
        ];
    }

    /** Open (or create) the database file inside `$directory`, creating it if needed. */
    public static function connect(string $directory): \PDO
    {
        if (!is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }

        $pdo = new \PDO('sqlite:' . $directory . '/' . self::DB_FILENAME);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }
}
