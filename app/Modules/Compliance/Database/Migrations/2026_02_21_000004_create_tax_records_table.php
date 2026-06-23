<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('transaction_id');
            $table->string('income_type', 50); // commission, gift_card_margin, stablecoin_profit
            $table->decimal('income_amount', 19, 4);
            $table->decimal('tax_rate', 5, 2);  // e.g., 5.00 for 5%
            $table->decimal('tax_amount', 19, 4);
            $table->integer('period_month');
            $table->integer('period_year');
            $table->timestampTz('retain_until')->nullable()->comment('Records must be retained until this date — PRD 7-year minimum compliance requirement');            
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id');
            $table->index(['period_year', 'period_month']);
            $table->index('transaction_id');
            $table->index('income_type');
            // Index for efficient archival queries: WHERE retain_until < now()
            $table->index('retain_until', 'tax_records_retain_until_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_records');
    }
};
