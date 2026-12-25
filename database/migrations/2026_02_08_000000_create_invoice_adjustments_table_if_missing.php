<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoice_adjustments')) {
            return;
        }

        Schema::create('invoice_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id');
            $table->unsignedBigInteger('invoice_id');
            $table->enum('type', ['extend', 'reduce', 'waive']);
            $table->unsignedBigInteger('amount')->default(0);
            $table->date('promised_date')->nullable();
            $table->string('reason', 255);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->dateTime('approved_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['kos_id', 'status']);
            $table->index('invoice_id');
            $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
            $table->foreign(['invoice_id', 'kos_id'])->references(['id', 'kos_id'])->on('invoices');
        });
    }

    public function down(): void
    {
        // Existing adjustment history belongs to the legacy application and is retained.
    }
};
