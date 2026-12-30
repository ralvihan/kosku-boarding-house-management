<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RoomCompetitionService
{
    public function rejectOthers(int $kosId, int $roomId, NotificationService $notifications): void
    {
        $room = (string) DB::table('rooms')->where('id', $roomId)->value('number');
        $invites = DB::table('kos_resident_invites')
            ->where('kos_id', $kosId)
            ->where('room_id', $roomId)
            ->where('status', 'submitted');
        $users = DB::table('users')->whereIn('email', (clone $invites)->pluck('email'))->pluck('id');
        $invites->update(['status' => 'rejected']);

        $requests = DB::table('tenancy_requests')
            ->where('kos_id', $kosId)
            ->where('type', 'move')
            ->where('target_room_id', $roomId)
            ->where('status', 'pending');
        $users = $users->merge(DB::table('tenancies')->whereIn('id', (clone $requests)->pluck('tenancy_id'))->pluck('user_id'));
        $requests->update(['status' => 'rejected']);

        foreach ($users->unique() as $userId) {
            $notifications->notifyUser((int) $userId, $kosId, 'request', 'Pengajuan kamar ditolak', "Kamar {$room} sudah diberikan ke pemohon lain. Silakan pilih kamar yang masih tersedia.", '/dashboard');
        }
    }
}
