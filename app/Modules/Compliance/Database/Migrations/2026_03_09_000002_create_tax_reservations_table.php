<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the tax_reservations table.
 *
 * When a tax event is assessed, a reservation holds the computed tax amount
 * until the transaction completes and the funds are remitted. This allows
 * accurate accounting of reserved-but-not-yet-remitted tax.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tax_event_id');

            $table->decimal('reserved_amount', 19, 4);
            $table->decimal('released_amount', 19, 4)->default(0);

            // Balance is computed on read: reserved_amount - released_amount
            // Stored for fast queries without needing a computed column
            $table->decimal('balance', 19, 4);

            $table->timestampsTz();

            $table->foreign('tax_event_id')
                ->references('id')
                ->on('tax_events')
                ->onDelete('cascade');

            $table->index('tax_event_id', 'tax_reservations_event_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_reservations');
    }
};
