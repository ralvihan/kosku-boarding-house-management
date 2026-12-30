<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CloseReports extends Command
{
    protected $signature = 'reports:close';

    protected $description = 'Selesaikan aduan yang tanggapannya tidak dibalas pengadu selama 3 hari';

    public function handle(): void
    {
        $ids = DB::table('kos_reports as r')
            ->join('kos_report_replies as p', fn ($j) => $j->on('p.report_id', '=', 'r.id')
                ->whereRaw('p.id = (select max(id) from kos_report_replies where report_id = r.id)'))
            ->where('r.status', 'diproses')
            ->whereColumn('p.user_id', '!=', 'r.reporter_id')
            ->where('p.created_at', '<=', now()->subDays(3))
            ->pluck('r.id');

        DB::table('kos_reports')->whereIn('id', $ids)->update(['status' => 'selesai', 'updated_at' => now()]);
        $this->info($ids->count().' aduan diselesaikan.');
    }
}
