<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kos_promotion_settings')) {
            return;
        }

        Schema::create('kos_promotion_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('price')->default(50000);
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->text('payment_instructions');
            $table->dateTime('updated_at')->useCurrent();
        });

        DB::table('kos_promotion_settings')->insert([
            'id' => 1,
            'price' => 50000,
            'duration_days' => 30,
            'payment_instructions' => '',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // This table may already contain the legacy application's settings.
    }
};
