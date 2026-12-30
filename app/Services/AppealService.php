<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppealService
{
    /**
     * @return array{context: string, type: string, open: bool, closed: ?object, accepted: bool, has_messages: bool}
     */
    public function state(object $request): array
    {
        $kos = DB::table('kos')->where('id', $request->kos_id)->first(['status', 'suspended_at']);
        $suspended = $kos->status === 'suspended' && $request->status === 'approved';

        $context = $suspended
            ? 's'.($kos->suspended_at ? Carbon::parse($kos->suspended_at)->timestamp : 0)
            : (string) (DB::table('kos_appeal_messages')->where('request_id', $request->id)->orderByDesc('id')->value('context') ?? 'registration');

        $messages = fn () => DB::table('kos_appeal_messages')->where('request_id', $request->id)->where('context', $context);
        $type = $context === 'registration' ? 'registration' : 'suspension';
        $closed = $messages()->where('kind', 'closed')->first();
        $active = $type === 'registration' ? $request->status === 'rejected' : $suspended;

        return [
            'context' => $context,
            'type' => $type,
            'open' => $active && $closed === null,
            'closed' => $closed,
            'accepted' => $type === 'registration' ? $request->status === 'approved' : $messages()->where('kind', 'accepted')->exists(),
            'has_messages' => $messages()->where('kind', 'message')->exists(),
        ];
    }

    public function requestForKos(int $kosId, int $ownerId): int
    {
        $id = DB::table('kos_registration_requests')->where('kos_id', $kosId)->orderByDesc('id')->value('id');

        return (int) ($id ?? DB::table('kos_registration_requests')->insertGetId([
            'kos_id' => $kosId,
            'applicant_id' => $ownerId,
            'status' => 'approved',
            'created_at' => now(),
        ]));
    }
}
