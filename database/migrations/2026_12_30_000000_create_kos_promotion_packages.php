<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kos_promotion_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 100);
            $table->string('description', 255);
            $table->string('banner_file', 60)->nullable();
            $table->unsignedBigInteger('price');
            $table->unsignedSmallInteger('duration_days');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('kos_promotions', function (Blueprint $table): void {
            $table->unsignedBigInteger('package_id')->nullable();
            $table->dateTime('paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kos_promotions', function (Blueprint $table): void {
            $table->dropColumn(['package_id', 'paused_at']);
        });
        Schema::dropIfExists('kos_promotion_packages');
    }
};
