<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PublicKosController extends Controller
{
    public function campuses(): JsonResponse
    {
        $campuses = DB::table('campuses')
            ->orderBy('city')
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'latitude', 'longitude'])
            ->map(static fn (\stdClass $campus): array => [
                'id' => (int) $campus->id,
                'name' => $campus->name,
                'city' => $campus->city,
                'latitude' => (float) $campus->latitude,
                'longitude' => (float) $campus->longitude,
            ]);

        return response()->json(['data' => $campuses]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'campus_id' => ['nullable', 'integer', 'min:1'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);

        return response()->json([
            'data' => $this->publicListings($filters),
        ]);
    }

    public function featured(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'campus_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json([
            'data' => $this->withAds($this->publicListings($filters, featuredOnly: true)),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        return response()->json(['data' => $this->detail($slug)]);
    }

    public function page(string $slug): InertiaResponse
    {
        return Inertia::render('KosDetail', [
            'slug' => $slug,
            'kos' => $this->detail($slug),
        ]);
    }

    private function withAds(array $listings): array
    {
        $ads = DB::table('kos_promotions as p')
            ->join('kos_promotion_packages as package', 'package.id', '=', 'p.package_id')
            ->where('p.status', 'approved')
            ->where('p.expires_at', '>', now())
            ->whereNull('p.paused_at')
            ->get(['p.kos_id', 'package.title', 'package.description', 'package.banner_file'])
            ->keyBy('kos_id');

        return array_map(static function (array $kos) use ($ads): array {
            $ad = $ads->get($kos['id']);
            $kos['ad'] = $ad === null ? null : [
                'title' => $ad->title,
                'description' => $ad->description,
                'banner_url' => \App\Services\PromotionPackageService::bannerUrl($ad->banner_file),
            ];

            return $kos;
        }, $listings);
    }

    public function recordPromotionEvent(string $slug, string $event): Response
    {
        abort_unless(in_array($event, ['view', 'click'], true), 404);

        $promotionId = DB::table('kos_promotions as p')
            ->join('kos as k', 'k.id', '=', 'p.kos_id')
            ->where('k.slug', $slug)
            ->where('k.status', 'verified')
            ->where('k.is_listed', true)
            ->where('p.status', 'approved')
            ->where('p.expires_at', '>', now())
            ->whereNull('p.paused_at')
            ->orderByDesc('p.id')
            ->value('p.id');

        if ($promotionId !== null) {
            DB::table('kos_promotion_events')->insert([
                'promotion_id' => $promotionId,
                'event_type' => $event,
                'occurred_at' => now(),
            ]);
        }

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(string $slug): array
    {
        abort_if($slug === '' || strlen($slug) > 160, 404);
        $kos = $this->publicKosQuery()
            ->where('k.slug', $slug)
            ->addSelect('k.rules', 'k.facilities')
            ->first();

        abort_if($kos === null, 404);

        $photoMap = $this->photosFor([(int) $kos->id]);
        $roomTypes = DB::table('room_types as rt')
            ->where('rt.kos_id', $kos->id)
            ->orderBy('rt.price_monthly')
            ->orderBy('rt.name')
            ->select([
                'rt.id',
                'rt.name',
                'rt.price_monthly',
                'rt.size_m2',
                'rt.description',
            ])
            ->selectSub(
                DB::table('rooms as available_rooms')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('available_rooms.room_type_id', 'rt.id')
                    ->whereColumn('available_rooms.kos_id', 'rt.kos_id')
                    ->where('available_rooms.status', 'available'),
                'available_rooms',
            )
            ->get()
            ->map(static fn (\stdClass $roomType): array => [
                'id' => (int) $roomType->id,
                'name' => $roomType->name,
                'price_monthly' => (int) $roomType->price_monthly,
                'size_m2' => $roomType->size_m2 === null ? null : (float) $roomType->size_m2,
                'description' => $roomType->description,
                'available_rooms' => (int) $roomType->available_rooms,
            ])
            ->all();

        return [
            ...$this->serializeListing($kos, $photoMap[(int) $kos->id] ?? []),
            'rules' => $kos->rules,
            'facilities' => $this->decodeFacilities($kos->facilities),
            'room_types' => $roomTypes,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function publicListings(array $filters, bool $featuredOnly = false): array
    {
        $query = $this->publicKosQuery();

        if ($featuredOnly) {
            $query->whereExists(function (Builder $promotions): void {
                $promotions->selectRaw('1')
                    ->from('kos_promotions as p')
                    ->whereColumn('p.kos_id', 'k.id')
                    ->where('p.status', 'approved')
                    ->whereRaw('p.expires_at > CURRENT_TIMESTAMP')
                    ->whereNull('p.paused_at');
            });
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(function (Builder $searchQuery) use ($pattern): void {
                $searchQuery->where('k.name', 'like', $pattern)
                    ->orWhere('k.city', 'like', $pattern)
                    ->orWhere('k.district', 'like', $pattern)
                    ->orWhere('k.address', 'like', $pattern);
            });
        }

        $campus = null;
        if (isset($filters['campus_id'])) {
            $campus = DB::table('campuses')
                ->where('id', (int) $filters['campus_id'])
                ->first(['latitude', 'longitude']);
            abort_if($campus === null, 404, 'Kampus tidak ditemukan.');
        }

        $listings = $query->orderByDesc('k.id')->get();
        $photoMap = $this->photosFor($listings->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $latitude = isset($filters['lat']) ? (float) $filters['lat'] : null;
        $longitude = isset($filters['lng']) ? (float) $filters['lng'] : null;
        $campusLatitude = $campus === null ? null : (float) $campus->latitude;
        $campusLongitude = $campus === null ? null : (float) $campus->longitude;

        $items = $listings->map(fn (\stdClass $kos): array => $this->serializeListing(
            $kos,
            $photoMap[(int) $kos->id] ?? [],
            $latitude,
            $longitude,
            $campusLatitude,
            $campusLongitude,
        ))->all();

        usort($items, function (array $left, array $right) use ($latitude, $longitude, $campus): int {
            if ($latitude !== null && $longitude !== null) {
                $comparison = $this->compareNullableDistance($left['distance_km'], $right['distance_km']);
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            if ($campus !== null) {
                $comparison = $this->compareNullableDistance($left['campus_distance_km'], $right['campus_distance_km']);
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            return ($right['rating'] <=> $left['rating'])
                ?: ($right['available_rooms'] <=> $left['available_rooms'])
                ?: ($right['id'] <=> $left['id']);
        });

        return $items;
    }

    private function publicKosQuery(): Builder
    {
        return DB::table('kos as k')
            ->leftJoin('rooms as r', 'r.kos_id', '=', 'k.id')
            ->leftJoin('tenancies as active_t', function (JoinClause $join): void {
                $join->on('active_t.room_id', '=', 'r.id')
                    ->on('active_t.kos_id', '=', 'r.kos_id')
                    ->where('active_t.status', '=', 'active');
            })
            ->leftJoin('room_types as rt', function (JoinClause $join): void {
                $join->on('rt.id', '=', 'r.room_type_id')
                    ->on('rt.kos_id', '=', 'r.kos_id');
            })
            ->leftJoin('reviews as rv', function (JoinClause $join): void {
                $join->on('rv.kos_id', '=', 'k.id')
                    ->where('rv.is_visible', '=', true);
            })
            ->where('k.status', 'verified')
            ->where('k.is_listed', true)
            ->select([
                'k.id',
                'k.name',
                'k.slug',
                'k.description',
                'k.address',
                'k.city',
                'k.district',
                'k.contact_phone',
                'k.gender_type',
                'k.latitude',
                'k.longitude',
            ])
            ->selectRaw('COALESCE(MIN(rt.price_monthly), 0) AS min_price')
            ->selectRaw('COUNT(DISTINCT r.id) AS room_count')
            ->selectRaw("COUNT(DISTINCT CASE WHEN r.status = 'available' THEN r.id END) AS available_rooms")
            ->selectRaw('COUNT(DISTINCT active_t.id) AS occupied_rooms')
            ->selectRaw('COALESCE(AVG(rv.rating), 0) AS rating')
            ->selectRaw('COUNT(DISTINCT rv.id) AS review_count')
            ->selectRaw('COALESCE(MIN(rt.size_m2), 0) AS min_size')
            ->groupBy('k.id');
    }

    /**
     * @param  array<int, int>  $kosIds
     * @return array<int, array<int, string>>
     */
    private function photosFor(array $kosIds): array
    {
        if ($kosIds === []) {
            return [];
        }

        return DB::table('kos_photos')
            ->whereIn('kos_id', $kosIds)
            ->orderBy('kos_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['kos_id', 'file_name', 'url'])
            ->reduce(function (array $photos, \stdClass $photo): array {
                $fileName = (string) ($photo->file_name ?? '');
                $url = $fileName !== ''
                    ? '/api/public/kos-photos/'.$fileName
                    : (string) ($photo->url ?? '');

                if ($url !== '') {
                    $photos[(int) $photo->kos_id][] = $url;
                }

                return $photos;
            }, []);
    }

    /**
     * @param  array<int, string>  $photos
     * @return array<string, mixed>
     */
    private function serializeListing(
        \stdClass $kos,
        array $photos,
        ?float $latitude = null,
        ?float $longitude = null,
        ?float $campusLatitude = null,
        ?float $campusLongitude = null,
    ): array {
        $kosLatitude = $kos->latitude === null ? null : (float) $kos->latitude;
        $kosLongitude = $kos->longitude === null ? null : (float) $kos->longitude;

        return [
            'id' => (int) $kos->id,
            'name' => $kos->name,
            'slug' => $kos->slug,
            'description' => $kos->description,
            'address' => $kos->address,
            'city' => $kos->city,
            'district' => $kos->district,
            'contact_phone' => $kos->contact_phone,
            'gender_type' => $kos->gender_type,
            'latitude' => $kosLatitude,
            'longitude' => $kosLongitude,
            'min_price' => (int) $kos->min_price,
            'room_count' => (int) $kos->room_count,
            'available_rooms' => (int) $kos->available_rooms,
            'occupied_rooms' => (int) $kos->occupied_rooms,
            'rating' => (float) $kos->rating,
            'review_count' => (int) $kos->review_count,
            'distance_km' => $latitude !== null && $longitude !== null && $kosLatitude !== null && $kosLongitude !== null
                ? $this->distanceKm($latitude, $longitude, $kosLatitude, $kosLongitude)
                : null,
            'campus_distance_km' => $campusLatitude !== null && $campusLongitude !== null && $kosLatitude !== null && $kosLongitude !== null
                ? $this->distanceKm($campusLatitude, $campusLongitude, $kosLatitude, $kosLongitude)
                : null,
            'min_size' => (float) $kos->min_size,
            'photos' => $photos,
        ];
    }

    private function compareNullableDistance(?float $left, ?float $right): int
    {
        if (($left === null) !== ($right === null)) {
            return $left === null ? 1 : -1;
        }

        return $left === null ? 0 : ($left <=> $right);
    }

    private function distanceKm(float $latitude1, float $longitude1, float $latitude2, float $longitude2): float
    {
        $radians = static fn (float $degrees): float => $degrees * M_PI / 180;
        $latitudeDelta = $radians($latitude2 - $latitude1);
        $longitudeDelta = $radians($longitude2 - $longitude1);
        $a = sin($latitudeDelta / 2) ** 2
            + cos($radians($latitude1)) * cos($radians($latitude2)) * sin($longitudeDelta / 2) ** 2;
        $a = min(1, $a);

        return 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * @return array<int, string>
     */
    private function decodeFacilities(?string $facilities): array
    {
        if ($facilities === null || trim($facilities) === '') {
            return [];
        }

        $decoded = json_decode($facilities, true);

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return [];
        }

        foreach ($decoded as $facility) {
            if (! is_string($facility)) {
                return [];
            }
        }

        return $decoded;
    }
}
