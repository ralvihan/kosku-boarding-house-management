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

        if (! Schema::hasTable('kos_appeal_messages')) {
            Schema::create('kos_appeal_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('request_id')->constrained('kos_registration_requests')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->boolean('is_admin')->default(false);
                $table->string('kind', 16)->default('message');
                $table->string('context', 32)->default('registration');
                $table->text('body');
                $table->timestamp('created_at')->useCurrent();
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

        if (! Schema::hasTable('kos_resident_invites')) {
            Schema::create('kos_resident_invites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kos_id')->constrained('kos')->cascadeOnDelete();
                $table->string('email');
                $table->string('token_hash', 64)->unique();
                $table->unsignedBigInteger('room_id')->nullable();
                $table->enum('status', ['sent', 'submitted', 'approved', 'rejected', 'cancelled'])->default('sent');
                $table->date('start_date')->nullable();
                $table->string('billing_cycle', 10)->nullable();
                $table->string('lease_type', 10)->nullable();
                $table->unsignedSmallInteger('months')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('note', 255)->nullable();
                $table->foreignId('created_by')->constrained('users');
                $table->dateTime('expires_at');
                $table->timestamp('created_at')->useCurrent();
                $table->index(['kos_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        // These tables may already contain legacy application data.
    }
};
