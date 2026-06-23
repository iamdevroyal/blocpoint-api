<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the self-referential foreign key for agent referrals.
     *
     * This migration runs AFTER create_agents_structure_tables so the agents
     * table already exists when the self-referencing FK is created.
     * PostgreSQL allows self-referential FKs but the constraint must be added
     * after the parent table is committed, which only works in a separate migration.
     */
    public function up(): void
    {
        Schema::connection('core')->table('agents', function (Blueprint $table) {
            $table->foreign('referred_by_id')
                  ->references('id')
                  ->on('agents')
                  ->nullOnDelete();
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::connection('core')->table('agents', function (Blueprint $table) {
            $table->dropForeign(['referred_by_id']);
        });
    }
};
