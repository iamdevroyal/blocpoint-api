<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the agent_settings table.
     *
     * Stores per-agent preferences and configuration toggles.
     * Deliberately kept separate from agent_profiles (PII / KYC identity data).
     *
     * One row per agent, created lazily on first settings update
     * (upsertSettings handles creation if absent).
     */
    public function up(): void
    {
        Schema::connection('core')->create('agent_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->unique();

            // ─── Notification preferences ────────────────────────────────────
            $table->boolean('notif_push')->default(true);
            $table->boolean('notif_email')->default(true);
            $table->boolean('notif_sms')->default(true);
            $table->boolean('notif_marketing')->default(false);

            // ─── Security / login preferences ────────────────────────────────
            $table->boolean('security_biometric_login')->default(false);
            $table->boolean('security_biometric_txn')->default(true);

            // ─── Tax compliance settings ──────────────────────────────────────
            $table->string('tax_tin', 12)->nullable();
            $table->boolean('tax_auto_remittance')->default(false);

            // ─── SoftPOS PIN (separate from login PIN) ────────────────────────
            $table->string('pos_pin_hash', 255)->nullable();

            $table->timestampsTz();

            $table->foreign('agent_id')
                  ->references('id')
                  ->on('agents')
                  ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('agent_settings');
    }
};
