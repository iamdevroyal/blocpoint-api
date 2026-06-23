<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('core')->create('tiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 50)->unique();
            $table->integer('level')->unique();
            $table->decimal('daily_limit', 19, 4);
            $table->decimal('single_txn_limit', 19, 4);
            $table->decimal('cash_out_limit', 19, 4);
            $table->timestampsTz();
        });

        Schema::connection('core')->create('agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('phone', 15)->unique();
            $table->string('pin_hash', 255);
            $table->uuid('tier_id');
            $table->string('status', 20)->default('active');

            // Referral tracking columns.
            // Note: referred_by_id FK constraint added in 2026_02_20_000003 migration
            // (after this table exists) to avoid self-referential constraint deadlock.
            $table->string('referral_code', 16)->nullable()->unique();
            $table->uuid('referred_by_id')->nullable();
            $table->timestamp('referral_rewarded_at')->nullable();

            $table->timestampsTz();

            $table->foreign('tier_id')->references('id')->on('tiers')->onDelete('restrict');

            $table->index('phone');
            $table->index('status');
            $table->index('referral_code');
            $table->index('referred_by_id');
        });

        Schema::connection('core')->create('agent_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->unique();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('bvn', 11)->nullable();
            $table->string('nin', 11)->nullable();
            $table->string('state', 50)->nullable();
            $table->string('lga', 50)->nullable();
            $table->text('address')->nullable();
            $table->string('business_name', 255)->nullable();
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('agent_profiles');
        Schema::connection('core')->dropIfExists('agents');
        Schema::connection('core')->dropIfExists('tiers');
    }
};
