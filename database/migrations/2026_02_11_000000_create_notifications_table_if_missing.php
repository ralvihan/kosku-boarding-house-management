<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifications')) {
            return;
        }

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('kos_id')->nullable();
            $table->string('type', 30);
            $table->string('title', 190);
            $table->string('body', 255)->default('');
            $table->string('link', 255)->default('');
            $table->unsignedInteger('qty')->default(1);
            $table->boolean('is_read')->default(false);
            $table->dateTime('created_at')->useCurrent();
            $table->index(['user_id', 'is_read', 'id']);
            $table->index(['user_id', 'kos_id', 'type', 'is_read']);
        });
    }

    public function down(): void
    {
        // Existing notification history is retained.
    }
};