<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the virtual_cardholders table.
 * Each agent can have one cardholder profile per provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('core')->create('virtual_cardholders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->index();
            $table->string('provider')->default('bridgecard');
            $table->string('provider_cardholder_id')->unique()->index();
            $table->enum('kyc_status', ['pending', 'verified', 'failed', 'manual_review'])
                  ->default('pending');
            $table->string('id_type')->nullable()->comment('e.g. NIGERIAN_BVN_VERIFICATION');
            $table->text('kyc_error_description')->nullable();
            $table->boolean('is_active')->default(false);
            $table->jsonb('meta_data')->nullable();
            $table->timestamps();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index(['agent_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('virtual_cardholders');
    }
};
