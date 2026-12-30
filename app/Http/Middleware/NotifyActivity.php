<?php

namespace App\Http\Middleware;

use App\Services\NotificationService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class NotifyActivity
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = now()->startOfSecond();
        $response = $next($request);

        if ($request->user() && ! $request->isMethodSafe() && $response->getStatusCode() < 300) {
            try {
                $this->dispatch($request, $response, $startedAt);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }

    private function dispatch(Request $request, Response $response, mixed $startedAt): void
    {
        $route = $request->route();
        $kosId = (int) $route?->parameter('kosId');
        $actor = $request->user();
        $data = $response instanceof JsonResponse ? (array) ($response->getData(true)['data'] ?? []) : [];
        $find = fn (string $table, mixed $id) => DB::table($table)->where('id', $id)->first();
        $send = function (?int $userId, ?int $kos, string $type, string $title, string $page) use ($actor): void {
            if (! $userId || $userId === $actor->id) {
                return;
            }
            $name = $kos ? (string) DB::table('kos')->where('id', $kos)->value('name') : '';
            $link = $kos && $page !== '/dashboard' ? "/kos/{$kos}/{$page}" : '/dashboard';
            $isi = $page === 'my-tenancy' ? "Buka untuk melihat rincian sewa dan tagihan kamu di {$name}." : "Buka untuk melihat rinciannya di {$name}.";
            $this->notifications->notifyUser($userId, $kos, $type, $title, $name === '' ? $title : $isi, $link);
        };
        $staff = fn (string $type, string $title, string $page) => $this->notifications->notifyKosStaff($kosId, $actor->id, $type, $title, "{$actor->name}: {$title}. Buka untuk melihat rinciannya.", "/kos/{$kosId}/{$page}");
        $resident = fn (mixed $tenancyId) => (int) DB::table('tenancies')->where('id', $tenancyId)->value('user_id');

        switch ($request->method().' '.$route?->uri()) {
            case 'POST api/kos/{kosId}/tenancies':
                $room = DB::table('tenancies as t')->join('rooms as r', 'r.id', '=', 't.room_id')->where('t.id', $data['id'] ?? 0)->value('r.number');
                $send($resident($data['id'] ?? 0), $kosId, 'request', "Mendaftarkan kamu sebagai penghuni kamar {$room}", 'my-tenancy');
                break;
            case 'POST api/kos/{kosId}/tenancies/{tenancyId}/end':
            case 'DELETE api/kos/{kosId}/tenancies/{tenancyId}/access':
                $send($resident($route->parameter('tenancyId')), $kosId, 'request', str_ends_with($route->uri(), 'end') ? 'Sewa kamu sudah berakhir' : 'Akses kos kamu dicabut', '/dashboard');
                break;
            case 'POST api/kos/{kosId}/requests/{requestId}/decide':
                $row = $find('tenancy_requests', $route->parameter('requestId'));
                $send($resident($row->tenancy_id), $kosId, 'request', $this->judulPengajuan($row), 'my-tenancy');
                break;
            case 'POST api/kos/{kosId}/invoices/generate':
                DB::table('invoices as i')->join('tenancies as t', 't.id', '=', 'i.tenancy_id')
                    ->where('i.kos_id', $kosId)->where('i.created_at', '>=', $startedAt)->distinct()->pluck('t.user_id')
                    ->each(fn ($userId) => $send((int) $userId, $kosId, 'payment', 'Tagihan baru', 'my-tenancy'));
                break;
            case 'POST api/kos/{kosId}/invoices/{invoiceId}/cash':
                $invoice = $find('invoices', $route->parameter('invoiceId'));
                $send($resident($invoice->tenancy_id), $kosId, 'payment', 'Pembayaran tunai dicatat', 'my-tenancy');
                $staff('payment', 'Pembayaran tunai diterima', 'billing');
                break;
            case 'POST api/kos/{kosId}/invoices/{invoiceId}/adjust':
                $invoice = $find('invoices', $route->parameter('invoiceId'));
                $pending = DB::table('invoice_adjustments')->where('invoice_id', $invoice->id)->where('status', 'pending')->exists();
                $pending
                    ? $staff('adjustment', 'Keringanan menunggu persetujuan', 'approvals/adjustment/'.DB::table('invoice_adjustments')->where('invoice_id', $invoice->id)->where('status', 'pending')->value('id'))
                    : $send($resident($invoice->tenancy_id), $kosId, 'adjustment', 'Tagihan kamu disesuaikan', 'my-tenancy');
                break;
            case 'POST api/kos/{kosId}/adjustments/{adjustmentId}/decide':
                $row = $find('invoice_adjustments', $route->parameter('adjustmentId'));
                $title = $this->judulKeringanan($row);
                if ((int) $row->requested_by !== $resident($find('invoices', $row->invoice_id)->tenancy_id)) {
                    $send((int) $row->requested_by, $kosId, 'adjustment', $title, 'billing');
                }
                $send($resident($find('invoices', $row->invoice_id)->tenancy_id), $kosId, 'adjustment', $title, 'my-tenancy');
                break;
            case 'POST api/kos/{kosId}/payments/{paymentId}/confirm':
            case 'POST api/kos/{kosId}/payments/{paymentId}/reject':
                $payment = $find('payments', $route->parameter('paymentId'));
                $invoice = $find('invoices', $payment->invoice_id);
                $send($resident($invoice->tenancy_id), $kosId, 'payment', ($payment->status === 'confirmed' ? 'Mengonfirmasi' : 'Menolak').' pembayaran kamu '.$this->rp($payment->amount).' untuk tagihan '.$this->tgl($invoice->period, 'F Y'), 'my-tenancy');
                $staff('payment', $payment->status === 'confirmed' ? 'Pembayaran diterima' : 'Pembayaran ditolak', 'billing');
                break;
            case 'POST api/admin/kos-requests/{requestId}/decide':
                $row = $find('kos_registration_requests', $route->parameter('requestId'));
                if ($row->status === 'approved') {
                    $send((int) $row->applicant_id, (int) $row->kos_id, 'request', 'Pengajuan kos disetujui', '/dashboard');
                } else {
                    $this->notifications->notifyUser((int) $row->applicant_id, (int) $row->kos_id, 'request', 'Pengajuan kos ditolak, kamu bisa ajukan banding', \Illuminate\Support\Str::limit(DB::table('kos')->where('id', $row->kos_id)->value('name').'. Alasan: '.$row->review_note, 250), "/appeals/{$row->id}");
                }
                break;
            case 'POST api/admin/kos/{kosId}/status':
                $row = $find('kos', $kosId);
                $title = match ($row->status) {
                    'suspended' => 'Kos ditangguhkan admin',
                    'inactive' => 'Kos dinonaktifkan admin',
                    default => 'Kos diaktifkan kembali',
                };
                $body = $row->status_note ? "{$row->name}. Alasan: {$row->status_note}" : $row->name;
                $this->notifications->notifyKosStaff($kosId, $actor->id, 'request', $title, \Illuminate\Support\Str::limit($body, 250), $row->status === 'inactive' ? '/dashboard' : "/kos/{$kosId}/dashboard");
                break;
            case 'POST api/kos/{kosId}/deactivation':
                $this->notifications->notifySuperAdmins('Pengajuan penonaktifan kos', (string) DB::table('kos')->where('id', $kosId)->value('name'), "/admin/properties/{$kosId}");
                break;
            case 'POST api/admin/kos/{kosId}/deactivation':
                $row = $find('kos', $kosId);
                $approved = $request->boolean('approve');
                $body = $row->name.'. Alasan: '.($approved ? $row->status_note : $request->input('note'));
                $this->notifications->notifyKosStaff($kosId, $actor->id, 'request', $approved ? 'Kos dinonaktifkan admin' : 'Pengajuan nonaktif ditolak', \Illuminate\Support\Str::limit($body, 250), $approved ? '/dashboard' : "/kos/{$kosId}/settings");
                break;
            case 'POST api/invites/accept':
                $joined = DB::table('kos_members')->where('user_id', $actor->id)->orderByDesc('created_at')->first();
                if ($joined) {
                    $this->notifications->notifyKosStaff((int) $joined->kos_id, $actor->id, 'request', 'Pengelola baru bergabung', $actor->name, "/kos/{$joined->kos_id}/members");
                }
                break;
            case 'DELETE api/kos/{kosId}/members/{userId}':
                $send((int) $route->parameter('userId'), $kosId, 'request', 'Kamu dikeluarkan dari pengelola', '/dashboard');
                break;
            case 'POST api/kos/{kosId}/reviews':
                $staff('request', 'Ulasan baru', 'ulasan');
                break;
            case 'POST api/kos/{kosId}/reviews/{reviewId}/reply':
                $review = $find('reviews', $route->parameter('reviewId'));
                $send($resident($review->tenancy_id), $kosId, 'announcement', 'Ulasan kamu dibalas', '/dashboard');
                break;
            case 'PUT api/kos/{kosId}/announcements/{announcementId}':
                $this->notifications->notifyKosMembers($kosId, $actor->id, 'announcement', 'Pengumuman diperbarui', (string) $request->input('title'), "/kos/{$kosId}/announcements");
                break;
        }
    }

    private function judulPengajuan(object $row): string
    {
        $ok = $row->status === 'approved';
        $apa = match ($row->type) {
            'move' => $ok
                ? "pindah kamar kamu dari {$row->from_room_number} ke {$row->to_room_number}"
                : 'pindah kamar kamu ke '.DB::table('rooms')->where('id', $row->target_room_id)->value('number'),
            'renew' => "perpanjangan sewa {$row->requested_months} bulan",
            default => 'keluar kos tanggal '.$this->tgl($row->requested_end_date),
        };
        $harga = $ok && $row->proposed_price ? ', harga sewa '.$this->rp($row->proposed_price) : '';
        $catatan = $row->note ? " (catatan: {$row->note})" : '';

        return ($ok ? 'Menyetujui ' : 'Menolak ').$apa.$harga.$catatan;
    }

    private function judulKeringanan(object $row): string
    {
        $periode = $this->tgl(DB::table('invoices')->where('id', $row->invoice_id)->value('period'), 'F Y');
        $apa = match ($row->type) {
            'extend' => "tunda bayar tagihan {$periode} sampai ".$this->tgl($row->promised_date),
            'reduce' => 'potongan '.$this->rp($row->amount)." untuk tagihan {$periode}",
            default => "pembebasan tagihan {$periode}",
        };

        return ($row->status === 'approved' ? 'Menyetujui ' : 'Menolak ').$apa;
    }

    private function tgl(?string $date, string $format = 'j F Y'): string
    {
        return $date ? Carbon::parse($date)->locale('id')->translatedFormat($format) : '-';
    }

    private function rp(mixed $amount): string
    {
        return 'Rp '.number_format((int) $amount, 0, ',', '.');
    }
}

