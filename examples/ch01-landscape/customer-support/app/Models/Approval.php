<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The persisted human-in-the-loop record.
 *
 * `requested_at` / `decided_at` are written by the application from an injected
 * clock, never by Eloquent timestamps — a test that asserts on a timestamp must
 * be asserting on a value the test itself chose.
 *
 * @property int $id
 * @property string $client_id
 * @property int $order_id
 * @property int $amount_cents
 * @property string $reason
 * @property string $state
 * @property string $requested_at
 * @property string|null $decided_at
 */
final class Approval extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'client_id',
        'order_id',
        'amount_cents',
        'reason',
        'state',
        'requested_at',
        'decided_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'order_id' => 'integer',
            'amount_cents' => 'integer',
        ];
    }
}
