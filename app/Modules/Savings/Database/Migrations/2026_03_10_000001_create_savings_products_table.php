<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the savings_products table on the core database.
 *
 * Stores configuration for each savings product (BlocFlex, BlocLock,
 * BlocGoal, BlocRound) including interest rates, accrual schedules,
 * amount limits, and lock-break policies.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('savings_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();                  // blocflex, bloclock, blocgoal, blocround
            $table->string('name', 100);
            $table->string('currency', 10)->default('NGN');
            $table->decimal('interest_rate', 6, 4)->default(0);   // annual rate e.g. 0.0500 = 5%
            $table->string('interest_type', 20)->default('simple'); // simple | tiered | none
            $table->string('accrual_frequency', 20)->default('daily');
            $table->string('payout_frequency', 20)->default('daily'); // daily | monthly | maturity
            $table->decimal('min_amount', 15, 2)->default(100);
            $table->decimal('max_amount', 15, 2)->nullable();
            $table->json('lock_break_policy')->nullable();         // configurable penalty rules for BlocLock
            $table->string('status', 20)->default('active');       // active | inactive
            $table->timestampsTz();

            $table->index('code',   'idx_savings_products_code');
            $table->index('status', 'idx_savings_products_status');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('savings_products');
    }
};
