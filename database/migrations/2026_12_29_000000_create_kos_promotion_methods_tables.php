<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kos_promotion_methods', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
            $table->string('name', 50);
            $table->string('kind', 10);
            $table->string('account_number', 30)->nullable();
            $table->string('account_name', 100)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedTinyInteger('position');
        });

        Schema::create('kos_promotion_payments', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->primary()->constrained('kos_promotions')->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('account_number', 30);
            $table->string('account_name', 100);
        });

        $methods = [['dana', 'DANA', 'wallet'], ['gopay', 'GoPay', 'wallet'], ['shopeepay', 'ShopeePay', 'wallet'], ['bca', 'BCA', 'bank'], ['seabank', 'SeaBank', 'bank']];

        foreach ($methods as $position => [$code, $name, $kind]) {
            DB::table('kos_promotion_methods')->insert(['code' => $code, 'name' => $name, 'kind' => $kind, 'position' => $position]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kos_promotion_payments');
        Schema::dropIfExists('kos_promotion_methods');
    }
};
