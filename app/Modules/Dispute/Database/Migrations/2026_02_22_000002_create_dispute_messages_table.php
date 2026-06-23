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
     * Create the dispute_messages table.
     *
     * A DisputeMessage is a single entry in the communication log between
     * an agent and an admin operator during dispute investigation.
     * sender_type distinguishes who sent the message: 'agent' or 'admin'.
     */
    public function up(): void
    {
        Schema::connection('core')->create('dispute_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Parent dispute
            $table->foreignUuid('dispute_id')
                ->constrained('disputes')
                ->cascadeOnDelete();

            // Who sent this message: 'agent' or 'admin'
            $table->string('sender_type', 10);

            // UUID of the sender (Agent.id or AdminUser.id depending on sender_type)
            $table->uuid('sender_id');

            // Message body
            $table->text('body');

            // Optional file attachment URLs (S3 / Bunny.net)
            $table->jsonb('attachments')->nullable();

            $table->timestampTz('created_at')->useCurrent();

            // Index for fetching all messages of a dispute in order
            $table->index(['dispute_id', 'created_at']);
        });
    }

    /**
     * Drop the dispute_messages table.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('dispute_messages');
    }
};
