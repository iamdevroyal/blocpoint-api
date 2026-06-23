<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the asset_realizations table.
 *
 * Records each disposal (sell/swap/off-ramp) of a digital asset.
 * Gain is computed as: proceeds − cost_basis.
 * Blocpoint tracks gains here for reporting but does NOT auto-deduct tax from users.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('asset_realizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');

            $table->string('asset', 20)->comment('e.g. USDT, USDC');
            $table->decimal('quantity', 28, 8)->comment('Quantity disposed');
            $table->decimal('cost_basis', 19, 4)->comment('FIFO-matched acquisition cost in NGN');
            $table->decimal('proceeds', 19, 4)->comment('Disposal proceeds in NGN');
            $table->decimal('gain', 19, 4)->comment('proceeds - cost_basis; negative = loss');

            $table->uuid('transaction_id')->nullable()->comment('Source stablecoin_sell or swap transaction');

            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id', 'asset_realizations_agent_idx');
            $table->index('transaction_id', 'asset_realizations_txn_idx');
            $table->index(['agent_id', 'asset'], 'asset_realizations_agent_asset_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('asset_realizations');
    }
};
