<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The database connection to use.
     *
     * @var string
     */
    protected $connection = 'core';

    /**
     * Create the disputes table.
     *
     * A Dispute is raised by an agent against a specific transaction.
     * Admin operators investigate, assign, and resolve disputes.
     * Resolution can optionally trigger a wallet refund.
     */
    public function up(): void
    {
        Schema::connection('core')->create('disputes', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // The transaction being disputed
            $table->foreignUuid('transaction_id')
                ->constrained('transactions')
                ->cascadeOnDelete();

            // Who raised the dispute
            $table->foreignUuid('agent_id')
                ->constrained('agents')
                ->cascadeOnDelete();

            // Dispute classification
            // Allowed: wrong_amount | failed_delivery | duplicate_charge | unauthorized | other
            $table->string('dispute_type', 50);

            // Agent's description of the issue
            $table->text('description');

            // Lifecycle status: open | under_review | resolved | closed
            $table->string('status', 20)->default('open');

            // Admin assigned to investigate (nullable until assigned)
            $table->uuid('assigned_to')->nullable();

            // Resolution outcome: refunded | rejected | no_action (set when resolved)
            $table->string('resolution', 20)->nullable();

            // Admin's written resolution notes
            $table->text('resolution_notes')->nullable();

            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            // Indexes for common query patterns
            $table->index('agent_id');
            $table->index('transaction_id');
            $table->index('status');
            $table->index('assigned_to');
        });
    }

    /**
     * Drop the disputes table.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('disputes');
    }
};
