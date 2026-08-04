<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The Eloquent record. It is a persistence detail and nothing else: the domain
 * never sees it — `App\Infrastructure\Eloquent\EloquentOrderRepository` maps it
 * to the framework-free `App\Domain\Support\Order` entity on the way out.
 *
 * That mapping is the price of keeping the domain pure, and it is the honest
 * one to pay in the single example in this repository that has a real bounded
 * context. Everywhere else in the repo, an Active Record model *is* the model.
 *
 * @property int $id
 * @property string $client_id
 * @property string $sku
 * @property string $product_name
 * @property string $order_date
 * @property int $amount_cents
 * @property string $status
 */
final class Order extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'id',
        'client_id',
        'sku',
        'product_name',
        'order_date',
        'amount_cents',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'amount_cents' => 'integer',
        ];
    }
}
