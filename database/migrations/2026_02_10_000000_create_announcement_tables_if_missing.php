<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kos_id');
                $table->foreignId('author_id')->constrained('users');
                $table->string('title', 150);
                $table->text('body');
                $table->timestamp('created_at')->useCurrent();
                $table->index(['kos_id', 'created_at']);
                $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('announcement_edits')) {
            Schema::create('announcement_edits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('announcement_id');
                $table->foreignId('editor_id')->constrained('users');
                $table->string('previous_title', 150);
                $table->text('previous_body');
                $table->dateTime('edited_at')->useCurrent();
                $table->index(['announcement_id', 'edited_at']);
                $table->foreign('announcement_id')->references('id')->on('announcements')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Existing announcements and edit history are retained.
    }
};
