<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the tax_events table.
 *
 * Each row represents a single assessed tax obligation tied to one transaction.
 * Unlike tax_records (which track agent income-level taxes), tax_events track
 * fee-level taxes: VAT on service fees and EMTL on qualifying transfers.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_events', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Source transaction
            $table->uuid('transaction_id')->nullable()->comment('UUID of the parent transaction');

            // Taxpayer
            $table->uuid('agent_id');

            // Tax classification
            $table->string('tax_type', 30)->comment('vat | emtl | digital_gain');

            // Tax base and computation
            $table->decimal('tax_base', 19, 4)->comment('The fee or principal amount that was taxed');
            $table->decimal('tax_rate', 8, 6)->comment('Decimal rate applied, e.g. 0.075 for 7.5%');
            $table->decimal('tax_amount', 19, 4)->comment('Computed: tax_base × tax_rate');

            // Lifecycle status
            $table->string('status', 20)->default('assessed')
                ->comment('assessed | reserved | remitted | reported_only | voided');

            $table->timestampsTz();

            // Foreign keys & indexes
            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id', 'tax_events_agent_idx');
            $table->index('transaction_id', 'tax_events_transaction_idx');
            $table->index('tax_type', 'tax_events_type_idx');
            $table->index('status', 'tax_events_status_idx');
            $table->index('created_at', 'tax_events_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_events');
    }
};
