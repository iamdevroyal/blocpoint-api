<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix sessions.user_id column type from BIGINT to UUID.
 *
 * Laravel's default sessions migration uses foreignId('user_id') which
 * creates an unsigned BIGINT column. Since agents use UUID primary keys,
 * writing a stateful Sanctum session throws SQLSTATE[22P02].
 *
 * This migration:
 *  1. Drops the existing session rows (they are ephemeral — no data loss)
 *  2. Drops the integer user_id column (with its index)
 *  3. Adds a new uuid user_id column with an index
 */
return new class extends Migration 
{
    /**
     * The database connection to use for this migration.
     * Sessions are stored on the core connection.
     */
    protected $connection = 'core';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Sessions are ephemeral — safe to truncate so we can alter the column
        DB::connection('core')->table('sessions')->truncate();

        Schema::connection('core')->table('sessions', function (Blueprint $table) {
            // Drop the existing bigint column and its index
            $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
        });

        Schema::connection('core')->table('sessions', function (Blueprint $table) {
            // Re-add as UUID
            $table->uuid('user_id')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::connection('core')->table('sessions')->truncate();

        Schema::connection('core')->table('sessions', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
        });

        Schema::connection('core')->table('sessions', function (Blueprint $table) {
            // Restore original bigint
            $table->unsignedBigInteger('user_id')->nullable()->index();
        });
    }
};
