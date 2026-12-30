<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kos_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kos_id')->index();
            $table->unsignedBigInteger('reporter_id')->index();
            $table->string('title', 150);
            $table->text('body');
            $table->string('status', 20)->default('baru');
            $table->text('reply')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('kos_report_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id')->index();
            $table->string('file_name', 100);
            $table->string('mime', 60);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kos_report_files');
        Schema::dropIfExists('kos_reports');
    }
};
