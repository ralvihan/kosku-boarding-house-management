<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_messages')) {
            return;
        }

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id');
            $table->unsignedBigInteger('sender_id');
            $table->text('body');
            $table->dateTime('created_at')->useCurrent();
            $table->index(['kos_id', 'id']);
        });
    }

    public function down(): void
    {
        // Existing chat history belongs to the legacy application and is retained.
    }
};
