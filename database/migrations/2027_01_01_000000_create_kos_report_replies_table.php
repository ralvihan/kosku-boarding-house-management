<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kos_report_replies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id')->index();
            $table->unsignedBigInteger('user_id');
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        // Tanggapan lama dipindah ke percakapan, atas nama pemilik kos.
        foreach (DB::table('kos_reports')->whereNotNull('reply')->where('reply', '!=', '')->get() as $r) {
            $owner = DB::table('kos_members')->where('kos_id', $r->kos_id)->where('role', 'owner')->value('user_id');
            if ($owner !== null) {
                DB::table('kos_report_replies')->insert(['report_id' => $r->id, 'user_id' => $owner, 'body' => $r->reply, 'created_at' => $r->updated_at ?? $r->created_at]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kos_report_replies');
    }
};
