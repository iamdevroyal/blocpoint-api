<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the asset_lots table.
 *
 * Tracks each stablecoin/crypto acquisition event (a "lot") with its
 * cost basis. Used with FIFO matching in asset_realizations to compute
 * capital gains when a user disposes of digital assets.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('asset_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');

            $table->string('asset', 20)->comment('e.g. USDT, USDC, BTC');
            $table->decimal('quantity', 28, 8)->comment('Total quantity acquired');
            $table->decimal('unit_cost', 19, 4)->comment('Cost per unit in NGN at acquisition');
            $table->decimal('remaining_quantity', 28, 8)->comment('Quantity not yet disposed; decreases on realization');
            $table->timestampTz('acquired_at');

            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id', 'asset_lots_agent_idx');
            $table->index(['agent_id', 'asset', 'acquired_at'], 'asset_lots_fifo_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('asset_lots');
    }
};
