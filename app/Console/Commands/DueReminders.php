<?php

namespace App\Console\Commands;

use App\Mail\DueReminderMail;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DueReminders extends Command
{
    protected $signature = 'reminders:due {--test= : Kirim contoh email ke alamat ini}';

    protected $description = 'Pengingat jatuh tempo: H-7, H-3, hari H, H+1';

    public function handle(NotificationService $notifications): void
    {
        if ($alamat = $this->option('test')) {
            Mail::to($alamat)->send(new DueReminderMail('Jatuh tempo 3 hari lagi', 'Penghuni', 'Kos Contoh', 'Tagihan Januari 2027, jatuh tempo 5 Januari 2027.'));
            $this->info("Contoh email dikirim ke {$alamat}.");

            return;
        }

        $teks = [7 => 'Jatuh tempo 7 hari lagi', 3 => 'Jatuh tempo 3 hari lagi', 0 => 'Jatuh tempo hari ini', -1 => 'Tagihan terlambat'];
        $rows = DB::table('invoices as i')->join('tenancies as t', 't.id', '=', 'i.tenancy_id')
            ->whereIn('i.status', ['unpaid', 'partial'])
            ->whereNotExists(fn ($q) => $q->from('payments as p')->whereColumn('p.invoice_id', 'i.id')->where('p.status', 'pending'))
            ->get(['i.kos_id', 'i.period', 't.user_id', DB::raw('COALESCE(i.promised_date, i.due_date) as due')]);

        foreach ($rows as $row) {
            $sisa = (int) Carbon::today()->diffInDays(Carbon::parse($row->due)->startOfDay(), false);
            if (! isset($teks[$sisa])) {
                continue;
            }
            $isi = 'Tagihan '.Carbon::parse($row->period)->locale('id')->translatedFormat('F Y').', jatuh tempo '.Carbon::parse($row->due)->locale('id')->translatedFormat('j F Y').'.';
            // Aman dijalankan ulang: pengingat yang sama tidak dikirim dua kali.
            if (! DB::table('notifications')->where('user_id', $row->user_id)->where('title', $teks[$sisa])->where('body', $isi)->exists()) {
                $notifications->notifyUser((int) $row->user_id, (int) $row->kos_id, 'payment', $teks[$sisa], $isi, '/calendar');
                // Email gagal tidak boleh menghentikan pengingat lain.
                try {
                    $user = DB::table('users')->where('id', $row->user_id)->first(['name', 'email']);
                    $kos = (string) DB::table('kos')->where('id', $row->kos_id)->value('name');
                    Mail::to($user->email)->send(new DueReminderMail($teks[$sisa], $user->name, $kos, $isi));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }
    }
}

