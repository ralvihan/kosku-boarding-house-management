<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            return;
        }

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id');
            $table->unsignedBigInteger('tenancy_id');
            $table->date('period');
            $table->unsignedBigInteger('amount');
            $table->date('due_date');
            $table->date('promised_date')->nullable();
            $table->enum('status', ['unpaid', 'pending_verification', 'partial', 'paid', 'waived', 'cancelled'])->default('unpaid');
            $table->dateTime('paid_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['id', 'kos_id']);
            $table->unique(['tenancy_id', 'period']);
            $table->index(['kos_id', 'status', 'due_date']);
            $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
            $table->foreign(['tenancy_id', 'kos_id'])->references(['id', 'kos_id'])->on('tenancies');
        });
    }

    public function down(): void
    {
        // Existing invoice data belongs to the legacy application and is retained.
    }
};
