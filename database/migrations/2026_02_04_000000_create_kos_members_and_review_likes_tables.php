<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kos_members')) {
            Schema::create('kos_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->constrained('kos')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('role', ['owner', 'manager', 'resident']);
                $table->timestamp('created_at')->nullable();
                $table->unique(['kos_id', 'user_id']);
                $table->index('user_id');
            });
        }

        if (! Schema::hasTable('review_likes')) {
            Schema::create('review_likes', function (Blueprint $table) {
                $table->unsignedBigInteger('review_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();
                $table->primary(['review_id', 'user_id']);
                $table->index('user_id');
                $table->foreign('review_id')->references('id')->on('reviews')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('kos_promotion_events')) {
            Schema::create('kos_promotion_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promotion_id')->constrained('kos_promotions')->cascadeOnDelete();
                $table->enum('event_type', ['view', 'click']);
                $table->dateTime('occurred_at')->useCurrent();
                $table->index(['promotion_id', 'event_type', 'occurred_at']);
            });
        }
    }

    public function down(): void
    {
        // These tables may already contain legacy application data.
    }
};
