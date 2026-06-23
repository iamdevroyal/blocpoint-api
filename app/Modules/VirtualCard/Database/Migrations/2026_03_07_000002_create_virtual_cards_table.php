<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the virtual_cards table.
 *
 * IMPORTANT: PAN, CVV, and expiry are NEVER stored here (PCI DSS compliance).
 * Sensitive data is retrieved via Bridgecard's Evervault relay one-time token flow.
 * The 'balance' and 'available_balance' fields are cached snapshots — not authoritative.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('core')->create('virtual_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->index();
            $table->uuid('cardholder_id')->index();
            $table->string('provider')->default('bridgecard');
            $table->string('provider_card_id')->unique()->index();
            $table->string('card_brand')->default('Mastercard');
            $table->string('card_type')->default('virtual');
            $table->string('card_currency', 3)->default('USD');
            $table->unsignedInteger('card_limit')->default(500000)
                  ->comment('500000 = $5,000 limit, 1000000 = $10,000 limit (cents)');
            $table->string('last_4', 4)->nullable();
            $table->enum('status', ['pending', 'active', 'frozen', 'deleted'])->default('pending');
            $table->unsignedBigInteger('balance')->default(0)
                  ->comment('Cached card balance in cents — not authoritative');
            $table->unsignedBigInteger('available_balance')->default(0)
                  ->comment('Cached available balance in cents');
            $table->boolean('is_active')->default(false);
            $table->boolean('is_deleted')->default(false);
            $table->boolean('blocked_due_to_fraud')->default(false);
            $table->boolean('pin_3ds_activated')->default(false);
            $table->jsonb('meta_data')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->foreign('cardholder_id')->references('id')->on('virtual_cardholders')->onDelete('cascade');
            $table->index(['agent_id', 'status']);
            $table->index(['agent_id', 'is_deleted']);
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('virtual_cards');
    }
};
