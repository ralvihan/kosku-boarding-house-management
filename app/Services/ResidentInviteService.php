<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class ResidentInviteService
{
    public function __construct(private TenancyService $tenancies, private NotificationService $notifications) {}

    /** @return array<string, mixed> */
    public function list(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user);

        return [
            'rooms' => $this->availableRooms($kosId),
            'invites' => DB::table('kos_resident_invites as i')
                ->leftJoin('rooms as r', 'r.id', '=', 'i.room_id')
                ->leftJoin('users as u', 'u.email', '=', 'i.email')
                ->where('i.kos_id', $kosId)->whereIn('i.status', ['sent', 'submitted'])
                ->where(fn ($query) => $query->where('i.status', 'submitted')->orWhere('i.expires_at', '>', now()))
                ->orderByDesc('i.id')
                ->get(['i.id', 'i.email', 'i.status', 'i.room_id', 'i.start_date', 'i.billing_cycle', 'i.lease_type', 'i.months', 'i.phone', 'i.note', 'i.expires_at', 'i.created_at', 'r.number as room_number', 'u.name'])
                ->all(),
        ];
    }

    /** Token asli hanya dikembalikan sekali, database cuma menyimpan hash-nya. */
    public function create(int $kosId, User $user, string $email, ?int $roomId): string
    {
        $this->authorize($kosId, $user);
        $email = mb_strtolower(trim($email));
        $isStaff = DB::table('kos_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.kos_id', $kosId)->where('m.role', '!=', 'resident')->whereRaw('LOWER(u.email) = ?', [$email])->exists();
        abort_if($isStaff, 409, 'Email itu pemilik atau pengelola kos ini.');
        abort_if($roomId !== null && ! DB::table('rooms')->where('kos_id', $kosId)->where('id', $roomId)->where('status', 'available')->exists(), 409, 'Kamar tidak tersedia.');

        $token = Str::random(48);
        DB::transaction(function () use ($kosId, $user, $email, $roomId, $token): void {
            // Link lama untuk email yang sama otomatis hangus.
            DB::table('kos_resident_invites')->where('kos_id', $kosId)->where('email', $email)
                ->whereIn('status', ['sent', 'submitted'])->update(['status' => 'cancelled']);
            DB::table('kos_resident_invites')->insert([
                'kos_id' => $kosId,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'room_id' => $roomId,
                'created_by' => $user->id,
                'expires_at' => now()->addHour(),
                'created_at' => now(),
            ]);
        });

        return $token;
    }

    /** @return array<string, mixed> */
    public function show(string $token, User $user): array
    {
        $invite = DB::table('kos_resident_invites')->where('token_hash', hash('sha256', $token))->first();
        // Akun lain tidak diberi detail apa pun tentang undangannya.
        if ($invite !== null && $invite->email !== mb_strtolower($user->email)) {
            return ['state' => 'wrong_account'];
        }
        if ($invite === null || in_array($invite->status, ['cancelled', 'rejected'], true)
            || ($invite->status === 'sent' && $invite->expires_at <= now()->toDateTimeString())) {
            return ['state' => 'invalid'];
        }
        if ($invite->status !== 'sent') {
            return ['state' => $invite->status];
        }

        $kos = DB::table('kos')->where('id', $invite->kos_id)->first(['name', 'rental_periods']);
        $rooms = $this->availableRooms((int) $invite->kos_id);
        if ($invite->room_id !== null) {
            $rooms = array_values(array_filter($rooms, fn (stdClass $r): bool => (int) $r->id === (int) $invite->room_id));
        }

        return [
            'state' => 'form',
            'kos_name' => $kos->name,
            'cycles' => json_decode((string) $kos->rental_periods, true) ?: ['monthly'],
            'rooms' => $rooms,
        ];
    }

    /** @param array<string, mixed> $data */
    public function submit(string $token, User $user, array $data): void
    {
        DB::transaction(function () use ($token, $user, $data): void {
            $invite = DB::table('kos_resident_invites')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_unless($invite !== null && $invite->email === mb_strtolower($user->email), 403, 'Undangan ini bukan untuk akun ini.');
            abort_unless($invite->status === 'sent' && $invite->expires_at > now()->toDateTimeString(), 409, 'Link sudah dipakai atau kedaluwarsa.');
            abort_unless($invite->room_id === null || (int) $invite->room_id === (int) $data['room_id'], 422, 'Kamar sudah ditentukan pemilik.');

            $room = DB::table('rooms as r')->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
                ->where('r.kos_id', $invite->kos_id)->where('r.id', $data['room_id'])->where('r.status', 'available')
                ->first(['rt.price_daily', 'rt.price_weekly', 'rt.price_monthly', 'rt.price_yearly']);
            abort_if($room === null, 409, 'Kamar sudah tidak tersedia.');
            $cycle = $data['billing_cycle'];
            $offered = json_decode((string) DB::table('kos')->where('id', $invite->kos_id)->value('rental_periods'), true) ?: ['monthly'];
            abort_unless(in_array($cycle, $offered, true) && (int) $room->{"price_{$cycle}"} > 0, 422, 'Periode sewa itu tidak tersedia untuk kamar ini.');

            // Sewa harian/mingguan selalu berjangka.
            $lease = in_array($cycle, ['daily', 'weekly'], true) ? 'fixed' : $data['lease_type'];
            $months = (int) ($data['months'] ?? 0);
            abort_if($lease === 'fixed' && $months < 1, 422, 'Isi durasi sewa.');

            DB::table('kos_resident_invites')->where('id', $invite->id)->update([
                'status' => 'submitted',
                'room_id' => $data['room_id'],
                'start_date' => $data['start_date'],
                'billing_cycle' => $cycle,
                'lease_type' => $lease,
                'months' => $lease === 'fixed' ? $months : 0,
                'phone' => $data['phone'],
                'note' => $data['note'] ?? null,
            ]);
            $this->notifications->notifyKosStaff((int) $invite->kos_id, $user->id, 'request', 'Calon penghuni mengisi undangan', $user->name.' ingin menempati kamar '.DB::table('rooms')->where('id', $data['room_id'])->value('number').' mulai '.Carbon::parse($data['start_date'])->locale('id')->translatedFormat('j F Y').'. Cek datanya lalu setujui atau tolak.', '/kos/'.$invite->kos_id.'/approvals/invite/'.$invite->id);
        });
    }

    public function decide(int $kosId, int $inviteId, User $user, bool $approve, int $dueDay, int $deposit): void
    {
        $this->authorize($kosId, $user);

        DB::transaction(function () use ($kosId, $inviteId, $user, $approve, $dueDay, $deposit): void {
            $invite = DB::table('kos_resident_invites')->where('kos_id', $kosId)->where('id', $inviteId)->lockForUpdate()->first();
            abort_unless($invite !== null && $invite->status === 'submitted', 409, 'Pengajuan ini sudah diputuskan.');

            if ($approve) {
                $this->tenancies->create($kosId, $user, (int) $invite->room_id, $invite->email, $invite->start_date, $invite->lease_type, (int) $invite->months, $dueDay, null, $deposit, $invite->billing_cycle);
            }
            DB::table('kos_resident_invites')->where('id', $inviteId)->update(['status' => $approve ? 'approved' : 'rejected']);
            if ($approve) {
                app(RoomCompetitionService::class)->rejectOthers($kosId, (int) $invite->room_id, $this->notifications);
            }

            $residentId = DB::table('users')->whereRaw('LOWER(email) = ?', [$invite->email])->value('id');
            if ($residentId !== null) {
                $kamar = DB::table('rooms')->where('id', $invite->room_id)->value('number');
                $this->notifications->notifyUser((int) $residentId, $kosId, 'request', $approve ? "Menyetujui pengajuan kos kamu, kamu terdaftar sebagai penghuni kamar {$kamar}" : "Menolak pengajuan kos kamu untuk kamar {$kamar}", (string) DB::table('kos')->where('id', $kosId)->value('name'), $approve ? '/kos/'.$kosId.'/my-tenancy' : '/dashboard');
            }
        });
    }

    public function cancel(int $kosId, int $inviteId, User $user): void
    {
        $this->authorize($kosId, $user);
        DB::table('kos_resident_invites')->where('kos_id', $kosId)->where('id', $inviteId)
            ->where('status', 'sent')->update(['status' => 'cancelled']);
    }

    /** @return array<int, stdClass> */
    private function availableRooms(int $kosId): array
    {
        return DB::table('rooms as r')->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('r.kos_id', $kosId)->where('r.status', 'available')->orderBy('r.number')
            ->get(['r.id', 'r.number', 'rt.name as type_name', 'rt.price_monthly'])->all();
    }

    private function authorize(int $kosId, User $user): void
    {
        $role = DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $user->id)->value('role');
        abort_unless(in_array($role, ['owner', 'manager'], true), 403, 'Akses ditolak.');
    }
}
