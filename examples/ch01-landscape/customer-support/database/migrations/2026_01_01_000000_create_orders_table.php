<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The TypeScript original's `orders` table, denormalised: each row carries the
 * SKU and product name its SQL JOIN used to add, because no worker in this port
 * ever needs a product nobody bought.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id')->index();
            $table->string('sku');
            $table->string('product_name');
            // ISO date as text: sortable as a string, and no timezone to get wrong.
            $table->string('order_date');
            // Money is stored in cents. Never a float, never a refund off by a penny.
            $table->integer('amount_cents');
            $table->string('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
