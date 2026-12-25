<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payments')) {
            return;
        }

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('amount');
            $table->enum('method', ['transfer', 'cash'])->default('transfer');
            $table->string('proof_url', 500)->nullable();
            $table->enum('status', ['pending', 'confirmed', 'rejected'])->default('pending');
            $table->string('note', 255)->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['kos_id', 'status']);
            $table->index('invoice_id');
            $table->foreign('kos_id')->references('id')->on('kos')->cascadeOnDelete();
            $table->foreign(['invoice_id', 'kos_id'])->references(['id', 'kos_id'])->on('invoices');
        });
    }

    public function down(): void
    {
        // Existing payment data belongs to the legacy application and is retained.
    }
};
