<?php

declare(strict_types=1);

namespace App\Infrastructure\Eloquent;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;

/**
 * Makes the on-disk SQLite file exist, migrated and seeded, before a console
 * command touches it.
 *
 * The TypeScript original keeps its sixteen orders in a module-level object, so
 * `npm run dev` and nothing else is enough to see the example work. Laravel's
 * idiomatic replacement is a real table — which is better (the approval rows
 * have to survive between `support:handle` and `support:approve`, and an
 * in-memory fixture cannot do that) but it would cost the reader a `migrate
 * --seed` step the TypeScript never asked for. So the commands provision the
 * database themselves on first run.
 *
 * Two things keep this honest rather than magic:
 *   - it is a no-op unless the connection is a real SQLite *file*, so the test
 *     suite's `:memory:` database and its `RefreshDatabase` trait are untouched;
 *   - it migrates once, on a database with no `orders` table. It never resets
 *     anything, so approvals you left pending yesterday are still pending.
 */
final readonly class SqliteStore
{
    private const string SENTINEL_TABLE = 'orders';

    public function __construct(
        private Repository $config,
        private DatabaseManager $db,
        private Kernel $artisan,
    ) {
    }

    public function ensureReady(): void
    {
        $path = $this->filePath();

        if ($path === null) {
            return;
        }

        if (! is_file($path)) {
            touch($path);
        }

        if ($this->db->connection()->getSchemaBuilder()->hasTable(self::SENTINEL_TABLE)) {
            return;
        }

        $this->artisan->call('migrate', ['--force' => true, '--seed' => true]);
    }

    /**
     * The SQLite file this run will use, or `null` when there is no file to
     * make: a `:memory:` database, or any non-SQLite connection.
     */
    private function filePath(): ?string
    {
        if ($this->config->get('database.default') !== 'sqlite') {
            return null;
        }

        $path = $this->config->get('database.connections.sqlite.database');

        if (! is_string($path) || $path === '' || $path === ':memory:') {
            return null;
        }

        return $path;
    }
}
