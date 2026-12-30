<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RoomManagementService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function roomTypes(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return DB::table('room_types as rt')
            ->where('rt.kos_id', $kosId)
            ->select(['rt.id', 'rt.name', 'rt.price_monthly', 'rt.price_daily', 'rt.price_weekly', 'rt.price_yearly', 'rt.size_m2', 'rt.description'])
            ->selectSub(
                DB::table('rooms')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('rooms.room_type_id', 'rt.id')
                    ->whereColumn('rooms.kos_id', 'rt.kos_id'),
                'room_count',
            )
            ->orderBy('rt.price_monthly')
            ->orderBy('rt.name')
            ->get()
            ->map(static fn (\stdClass $type): array => [
                'id' => (int) $type->id,
                'name' => $type->name,
                'price_monthly' => (int) $type->price_monthly,
                    'price_daily' => $type->price_daily === null ? null : (int) $type->price_daily,
                    'price_weekly' => $type->price_weekly === null ? null : (int) $type->price_weekly,
                    'price_yearly' => $type->price_yearly === null ? null : (int) $type->price_yearly,
                'size_m2' => $type->size_m2 === null ? null : (float) $type->size_m2,
                'description' => $type->description,
                'room_count' => (int) $type->room_count,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rooms(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return DB::table('rooms as r')
            ->join('room_types as rt', function ($join): void {
                $join->on('rt.id', '=', 'r.room_type_id')
                    ->on('rt.kos_id', '=', 'r.kos_id');
            })
            ->leftJoin('tenancies as t', function ($join): void {
                $join->on('t.room_id', '=', 'r.id')
                    ->on('t.kos_id', '=', 'r.kos_id')
                    ->where('t.status', '=', 'active');
            })
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where('r.kos_id', $kosId)
            ->select([
                'r.id',
                'r.room_type_id',
                'rt.name as type_name',
                'r.number',
                'r.floor',
                'r.status',
                'u.name as resident_name',
                'u.avatar_file',
                't.id as tenancy_id',
            ])
            ->orderBy('r.number')
            ->get()
            ->map(static function (\stdClass $room): array {
                $avatar = (string) ($room->avatar_file ?? '');

                return [
                    'id' => (int) $room->id,
                    'room_type_id' => (int) $room->room_type_id,
                    'type_name' => $room->type_name,
                    'number' => $room->number,
                    'floor' => $room->floor === null ? null : (int) $room->floor,
                    'status' => $room->tenancy_id === null ? $room->status : 'occupied',
                    'resident_name' => $room->resident_name,
                    'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'tenancy_id' => $room->tenancy_id === null ? null : (int) $room->tenancy_id,
                ];
            })
            ->all();
    }

    /**
     * @param  array{name: string, price_monthly: int, size_m2?: float|null}  $input
     */
    public function createRoomType(int $kosId, User $user, array $input): int
    {
        $this->authorize($kosId, $user, ['owner']);

        return (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => $input['name'],
            'price_monthly' => $input['price_monthly'],
            'size_m2' => $input['size_m2'] ?? null,
                'price_daily' => $input['price_daily'] ?? null,
                'price_weekly' => $input['price_weekly'] ?? null,
                'price_yearly' => $input['price_yearly'] ?? null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array{name: string, price_monthly: int, size_m2?: float|null}  $input
     */
    public function updateRoomType(int $kosId, int $typeId, User $user, array $input): void
    {
        $this->authorize($kosId, $user, ['owner']);
        $exists = DB::table('room_types')->where('id', $typeId)->where('kos_id', $kosId)->exists();
        abort_unless($exists, 404, 'Tipe kamar tidak ditemukan.');

        DB::table('room_types')
            ->where('id', $typeId)
            ->where('kos_id', $kosId)
            ->update([
                'name' => $input['name'],
                'price_monthly' => $input['price_monthly'],
                'size_m2' => $input['size_m2'] ?? null,
                'price_daily' => $input['price_daily'] ?? null,
                'price_weekly' => $input['price_weekly'] ?? null,
                'price_yearly' => $input['price_yearly'] ?? null,
            ]);
    }

    public function deleteRoomType(int $kosId, int $typeId, User $user): void
    {
        $this->authorize($kosId, $user, ['owner']);

        DB::transaction(function () use ($kosId, $typeId): void {
            $typeExists = DB::table('room_types')
                ->where('id', $typeId)
                ->where('kos_id', $kosId)
                ->lockForUpdate()
                ->exists();
            abort_unless($typeExists, 404, 'Tipe kamar tidak ditemukan.');

            $hasRooms = DB::table('rooms')
                ->where('room_type_id', $typeId)
                ->where('kos_id', $kosId)
                ->exists();
            abort_if($hasRooms, 409, 'Tipe kamar masih digunakan oleh kamar.');

            DB::table('room_types')->where('id', $typeId)->where('kos_id', $kosId)->delete();
        });
    }

    /**
     * @param  array{room_type_id: int, number: string, floor?: int|null}  $input
     */
    public function createRoom(int $kosId, User $user, array $input): int
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $typeExists = DB::table('room_types')
            ->where('id', $input['room_type_id'])
            ->where('kos_id', $kosId)
            ->exists();
        abort_unless($typeExists, 422, 'Tipe kamar tidak valid untuk kos ini.');

        try {
            return (int) DB::table('rooms')->insertGetId([
                'kos_id' => $kosId,
                'room_type_id' => $input['room_type_id'],
                'number' => $input['number'],
                'floor' => $input['floor'] ?? null,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Nomor kamar sudah ada.');
        }
    }

    public function setRoomStatus(int $kosId, int $roomId, User $user, string $status): void
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        abort_unless(in_array($status, ['available', 'maintenance'], true), 422, 'Status harus available atau maintenance.');
        $roomExists = DB::table('rooms')->where('id', $roomId)->where('kos_id', $kosId)->exists();
        abort_unless($roomExists, 404, 'Kamar tidak ditemukan.');

        DB::transaction(function () use ($kosId, $roomId, $status): void {
            $activeTenancy = DB::table('tenancies')
                ->where('room_id', $roomId)
                ->where('kos_id', $kosId)
                ->where('status', 'active')
                ->exists();
            abort_if($activeTenancy, 409, 'Kamar sedang terisi.');

            DB::table('rooms')->where('id', $roomId)->where('kos_id', $kosId)->update(['status' => $status]);
        });
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function authorize(int $kosId, User $user, array $roles): string
    {
        $role = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->value('role');
        abort_if($role === null, 403, 'Kamu bukan anggota kos ini.');
        abort_unless(in_array($role, $roles, true), 403, 'Akses ditolak.');

        return (string) $role;
    }
}
