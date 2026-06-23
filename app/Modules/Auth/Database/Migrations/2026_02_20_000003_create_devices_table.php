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
        Schema::connection('core')->create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('device_id')->unique();
            $table->string('device_model')->nullable();
            $table->string('os_version')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestampTz('last_active_at')->nullable();
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('device_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('devices');
    }
};
