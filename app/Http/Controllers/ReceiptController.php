<?php

namespace App\Http\Controllers;

use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReceiptController extends Controller
{
    public function show(Request $request, int $kosId): Response
    {
        $data = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->join('tenancies as t', 't.id', '=', 'i.tenancy_id')
            ->join('rooms as r', 'r.id', '=', 't.room_id')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('kos as k', 'k.id', '=', 'p.kos_id')
            ->leftJoin('users as c', 'c.id', '=', 'p.confirmed_by')
            ->where('p.kos_id', $kosId)
            ->where('p.id', (int) $request->route('paymentId'))
            ->where('p.status', 'confirmed')
            ->first([
                'p.id', 'p.amount', 'p.method', 'p.confirmed_at', 'p.created_at', 'i.period', 'i.id as invoice_id', 'i.amount as invoice_amount', 'i.due_date',
                'u.email as resident_email', 'u.phone as resident_phone', 'c.email as receiver_email', 'c.phone as receiver_phone', 't.user_id',
                'r.number as room', 'u.name as resident', 'k.name as kos', 'k.address', 'k.city', 'c.name as receiver',
            ]);
        abort_if($data === null, 404, 'Kwitansi hanya tersedia untuk pembayaran yang sudah dikonfirmasi.');

        $user = $request->user();
        $staff = DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $user->id)->whereIn('role', ['owner', 'manager'])->exists();
        abort_unless($staff || (int) $data->user_id === (int) $user->id, 403, 'Akses ditolak.');
        abort_unless(class_exists(Dompdf::class), 503, 'Pustaka PDF belum dipasang. Jalankan: composer require dompdf/dompdf');

        $data->reduced = (int) DB::table('invoice_adjustments')->where('invoice_id', $data->invoice_id)
            ->where('status', 'approved')->whereIn('type', ['reduce', 'waive'])->sum('amount');
        // Pembayaran yang dikonfirmasi sebelum kwitansi ini, supaya sisa tagihannya sesuai urutan bayar.
        $data->paid_before = (int) DB::table('payments')->where('invoice_id', $data->invoice_id)->where('status', 'confirmed')
            ->where(fn ($q) => $q->where('confirmed_at', '<', $data->confirmed_at)
                ->orWhere(fn ($w) => $w->where('confirmed_at', $data->confirmed_at)->where('id', '<', $data->id)))
            ->sum('amount');

        $number = sprintf('KW-%03d-%06d', $kosId, $data->id);
        $pdf = new Dompdf;
        $pdf->loadHtml(view('pdf.receipt', ['data' => $data, 'number' => $number])->render());
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$number}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
