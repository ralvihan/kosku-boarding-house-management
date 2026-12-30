<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenancy_requests')) {
            return;
        }

        Schema::create('tenancy_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id');
            $table->unsignedBigInteger('tenancy_id');
            $table->enum('type', ['renew', 'checkout', 'move']);
            $table->unsignedBigInteger('target_room_type_id')->nullable();
            $table->unsignedBigInteger('target_room_id')->nullable();
            $table->string('from_room_number', 20)->nullable();
            $table->string('to_room_number', 20)->nullable();
            $table->unsignedSmallInteger('requested_months')->nullable();
            $table->date('requested_end_date')->nullable();
            $table->unsignedBigInteger('proposed_price')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->string('note', 255)->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->dateTime('decided_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['kos_id', 'status']);
            $table->index('tenancy_id');
            $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
            $table->foreign(['tenancy_id', 'kos_id'])->references(['id', 'kos_id'])->on('tenancies');
        });
    }

    public function down(): void
    {
        // Existing tenancy request history belongs to the legacy application and is retained.
    }
};
