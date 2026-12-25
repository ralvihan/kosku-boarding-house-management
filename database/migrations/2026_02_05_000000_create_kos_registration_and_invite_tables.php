<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kos_registration_requests')) {
            Schema::create('kos_registration_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->unique()->constrained('kos')->cascadeOnDelete();
                $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->string('review_note', 255)->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users');
                $table->dateTime('reviewed_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['status', 'created_at']);
                $table->index(['applicant_id', 'status']);
            });
        }

        if (! Schema::hasTable('kos_invites')) {
            Schema::create('kos_invites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->constrained('kos')->cascadeOnDelete();
                $table->string('code', 32)->unique();
                $table->enum('role', ['manager', 'resident']);
                $table->foreignId('created_by')->constrained('users');
                $table->dateTime('expires_at');
                $table->foreignId('used_by')->nullable()->constrained('users');
                $table->dateTime('used_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index('kos_id');
            });
        }
    }

    public function down(): void
    {
        // These tables may already contain legacy application data.
    }
};
