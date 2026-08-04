<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The order lifecycle, from the TypeScript original's `database/seed.sql`.
 */
enum OrderStatus: string
{
    case Ordered = 'ordered';
    case Processing = 'processing';
    case Delivered = 'delivered';
    case Returned = 'returned';
}
