<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The whole data layer: one parameterised read.
 *
 * Three columns are projected, not `SELECT *`. That is the interesting decision
 * in this file: `customer_id` and `created_at` exist in the table and never
 * reach the model, because a tool result is context the model pays for and is
 * data an attacker may eventually see. Choose the columns on the server.
 */
final readonly class OrdersRepository
{
    /** Reproduced verbatim from the TypeScript `mcp-server/server.ts`. */
    private const string SELECT_ORDERS =
        'SELECT id, status, total FROM orders WHERE customer_id = ? ORDER BY id LIMIT ?';

    public function __construct(private \PDO $pdo)
    {
    }

    /** @return list<array{id: string, status: string, total: float}> */
    public function ordersFor(string $customerId, int $limit): array
    {
        $statement = $this->pdo->prepare(self::SELECT_ORDERS);
        $statement->bindValue(1, $customerId, \PDO::PARAM_STR);
        $statement->bindValue(2, $limit, \PDO::PARAM_INT);
        $statement->execute();

        $rows = [];
        /** @var array{id: string, status: string, total: string|float} $row */
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $rows[] = [
                'id' => $row['id'],
                'status' => $row['status'],
                // SQLite REAL comes back as a PHP float here, but PDO drivers
                // differ; the wire contract says number, so make it one.
                'total' => (float) $row['total'],
            ];
        }

        return $rows;
    }
}
