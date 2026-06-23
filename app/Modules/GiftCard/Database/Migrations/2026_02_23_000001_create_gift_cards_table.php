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
        Schema::connection('core')->create('gift_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('category', 50); // Steam, Razor, iTunes, etc.
            $table->decimal('fixed_amount', 19, 4)->nullable();
            $table->decimal('rate_multiplier', 8, 4); // Profit margin multiplier
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('core')->create('gift_card_inventories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gift_card_id');
            $table->string('card_code', 255)->unique();
            $table->string('pin', 100)->nullable();
            $table->string('status', 20)->default('available'); // available, sold, void
            $table->uuid('transaction_id')->nullable();
            $table->timestampsTz();

            $table->foreign('gift_card_id')->references('id')->on('gift_cards')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('gift_card_inventories');
        Schema::connection('core')->dropIfExists('gift_cards');
    }
};
