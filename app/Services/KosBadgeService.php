<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class KosBadgeService
{
    private const MENUS = [
        'owner' => ['rooms', 'tenancies', 'approvals', 'billing', 'billing/pembayaran', 'chat', 'announcements', 'ulasan', 'settings', 'members', 'promotion'],
        'manager' => ['rooms', 'tenancies', 'approvals', 'billing', 'billing/pembayaran', 'chat', 'announcements', 'ulasan'],
        'resident' => ['my-tenancy', 'tenancies', 'chat', 'announcements', 'ulasan'],
    ];

    /**
     * @return array<string, int>
     */
    public function counts(int $kosId, int $userId, string $role): array
    {
        $prefix = "/kos/{$kosId}/";
        $counts = [];
        $links = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('kos_id', $kosId)
            ->where('is_read', false)
            ->where('link', 'like', $prefix.'%')
            ->select('link')
            ->selectRaw('SUM(qty) as total')
            ->groupBy('link')
            ->get();

        foreach ($links as $row) {
            $path = substr($row->link, strlen($prefix));
            $menu = $path === 'billing/pembayaran' ? $path : explode('/', $path)[0];
            $menu = $menu === 'reviews' ? 'ulasan' : $menu;
            $counts[$menu] = ($counts[$menu] ?? 0) + (int) $row->total;
        }

        if (in_array($role, ['owner', 'manager'], true)) {
            $counts['approvals'] = $this->pending('tenancy_requests', $kosId)
                + $this->pending('invoice_adjustments', $kosId)
                + DB::table('kos_resident_invites')->where('kos_id', $kosId)->where('status', 'submitted')->count();
            $counts['billing/pembayaran'] = $this->pending('payments', $kosId);
            $counts['billing'] = $this->overdue($kosId);
        }

        return array_filter(array_intersect_key($counts, array_flip(self::MENUS[$role] ?? [])));
    }

    private function pending(string $table, int $kosId): int
    {
        return DB::table($table)->where('kos_id', $kosId)->where('status', 'pending')->count();
    }

    private function overdue(int $kosId): int
    {
        return DB::table('invoices as invoice')
            ->where('invoice.kos_id', $kosId)
            ->whereIn('invoice.status', ['unpaid', 'pending_verification', 'partial'])
            ->whereRaw(
                'invoice.amount - COALESCE((SELECT SUM(adjustment.amount) FROM invoice_adjustments adjustment WHERE adjustment.invoice_id = invoice.id AND adjustment.status = ? AND adjustment.type IN (?, ?)), 0) - COALESCE((SELECT SUM(payment.amount) FROM payments payment WHERE payment.invoice_id = invoice.id AND payment.status = ?), 0) > 0',
                ['approved', 'reduce', 'waive', 'confirmed'],
            )
            ->where(function ($query): void {
                $query->where('invoice.status', 'partial')
                    ->orWhereRaw('COALESCE(invoice.promised_date, invoice.due_date) < ?', [now()->toDateString()]);
            })
            ->whereExists(function ($tenancy): void {
                $tenancy->selectRaw('1')
                    ->from('tenancies')
                    ->whereColumn('tenancies.id', 'invoice.tenancy_id')
                    ->whereColumn('tenancies.kos_id', 'invoice.kos_id')
                    ->where('tenancies.status', 'active');
            })
            ->whereNotExists(function ($payment): void {
                $payment->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.invoice_id', 'invoice.id')
                    ->whereColumn('payments.kos_id', 'invoice.kos_id')
                    ->where('payments.status', 'pending');
            })
            ->count();
    }
}

