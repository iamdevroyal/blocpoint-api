<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the savings_yield_ledger table on the core database.
 *
 * Tracks the treasury/provider-side yield allocation for admin reporting
 * and revenue transparency. Records the gross yield received, the portion
 * distributed to users, and Blocpoint's revenue spread.
 *
 * platform_spread = gross_yield - user_yield
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('savings_yield_ledger', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('product_code', 20);
            $table->string('provider_ref', 100)->nullable();       // external treasury reference
            $table->date('allocation_date');
            $table->decimal('gross_yield', 15, 2);                 // total yield received from treasury
            $table->decimal('user_yield', 15, 2);                  // total distributed to users
            $table->decimal('platform_spread', 15, 2);             // Blocpoint revenue
            $table->string('status', 20)->default('allocated');    // allocated | reconciled
            $table->json('metadata')->nullable();
            $table->timestampsTz();

            $table->index('product_code',     'idx_savings_yield_product');
            $table->index('allocation_date',  'idx_savings_yield_date');
            $table->index('status',           'idx_savings_yield_status');

            $table->foreign('product_code')
                ->references('code')
                ->on('savings_products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('savings_yield_ledger');
    }
};
