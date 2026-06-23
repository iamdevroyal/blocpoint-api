<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create the personal_access_tokens table on the 'core' database connection.
 *
 * Sanctum's default migration targets the default connection, but the Agent
 * model (and its custom PersonalAccessToken model) live on 'core'. This
 * migration explicitly creates the table there so token issuance works.
 */
return new class extends Migration
{
    /**
     * Target the core financial database.
     */
    protected $connection = 'core';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('core')->create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');   // Agent uses HasUuids — tokenable_id must be UUID not bigint
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('personal_access_tokens');
    }
};
