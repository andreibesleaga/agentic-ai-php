<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Order;
use Illuminate\Database\Seeder;

/**
 * The sixteen rows of the TypeScript original's `database/seed.sql`, verbatim —
 * same ids, same SKUs, same dates, same statuses, same amounts.
 *
 * This is the idiomatic Laravel replacement for the TypeScript's in-memory
 * fixture object: `php artisan migrate --seed` and the example has data. No
 * factory and no Faker, because a randomised fixture would make the end-to-end
 * transcript unassertable.
 *
 * Amounts are in cents. `129999` is `$1,299.99`.
 */
final class OrderSeeder extends Seeder
{
    /**
     * @var list<array{int, string, string, string, string, int, string}>
     */
    private const array ROWS = [
        [1, 'CLT-001', 'LAP-PRO-15', 'ProBook Laptop 15"', '2025-01-15', 129999, 'delivered'],
        [2, 'CLT-001', 'ACC-KBRD', 'Wireless Keyboard', '2025-03-20', 14999, 'delivered'],
        [3, 'CLT-002', 'PHN-PRO-MAX', 'SmartPhone Pro Max', '2024-06-10', 119999, 'delivered'],
        [4, 'CLT-002', 'ACC-HDPH', 'Noise-Cancel Headphones', '2025-02-01', 29999, 'delivered'],
        [5, 'CLT-003', 'TAB-PRO-12', 'ProTab 12"', '2024-11-01', 89999, 'delivered'],
        [6, 'CLT-003', 'LAP-AIR-13', 'AirBook Laptop 13"', '2025-05-15', 99999, 'delivered'],
        [7, 'CLT-004', 'LAP-GAM-17', 'GameBook 17"', '2025-08-20', 189999, 'delivered'],
        [8, 'CLT-005', 'PHN-PRO', 'SmartPhone Pro', '2024-03-01', 99999, 'delivered'],
        [9, 'CLT-005', 'TAB-AIR-10', 'AirTab 10"', '2025-09-10', 59999, 'delivered'],
        [10, 'CLT-006', 'LAP-STU-14', 'StudentBook 14"', '2025-07-01', 69999, 'delivered'],
        [11, 'CLT-007', 'PHN-FOLD', 'SmartPhone Fold', '2025-11-15', 179999, 'delivered'],
        [12, 'CLT-008', 'PHN-LITE', 'SmartPhone Lite', '2025-04-01', 49999, 'delivered'],
        [13, 'CLT-009', 'TAB-MINI-8', 'MiniTab 8"', '2025-06-20', 39999, 'delivered'],
        [14, 'CLT-010', 'TAB-PRO-15', 'ProTab 15" XL', '2025-01-10', 119999, 'delivered'],
        [15, 'CLT-001', 'ACC-CHRG', 'Fast Charger 65W', '2025-12-01', 4999, 'delivered'],
        // The one non-refundable row: it is what makes the "not eligible"
        // branch of the billing worker reachable from the CLI.
        [16, 'CLT-002', 'ACC-CASE-P', 'Phone Case Pro', '2025-10-05', 3999, 'returned'],
    ];

    public function run(): void
    {
        foreach (self::ROWS as [$id, $clientId, $sku, $name, $date, $cents, $status]) {
            Order::query()->updateOrCreate(['id' => $id], [
                'client_id' => $clientId,
                'sku' => $sku,
                'product_name' => $name,
                'order_date' => $date,
                'amount_cents' => $cents,
                'status' => $status,
            ]);
        }
    }
}
