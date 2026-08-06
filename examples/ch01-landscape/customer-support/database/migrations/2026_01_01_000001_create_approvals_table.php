<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where refunds wait for a person. The TypeScript original keeps this in a
 * LangGraph checkpoint that a manager page reads; a row outlives the process,
 * which is the point of a human-in-the-loop step.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id')->index();
            $table->integer('order_id');
            $table->integer('amount_cents');
            $table->string('reason');
            $table->string('state')->index();
            $table->string('requested_at');
            $table->string('decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
