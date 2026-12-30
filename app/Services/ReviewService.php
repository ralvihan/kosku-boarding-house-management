<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    /**
     * @return array<string, mixed>
     */
    public function publicList(string $slug, ?User $user, int $rating = 0, int $beforeId = 0): array
    {
        $userId = $user === null ? 0 : (int) $user->id;
        // Anggota kos tetap bisa membuka ulasan walau kosnya belum tampil di halaman publik.
        $kos = DB::table('kos')->where('slug', $slug)->first(['id', 'status', 'is_listed']);
        abort_if($kos === null, 404, 'Kos tidak ditemukan.');
        $isPublic = $kos->status === 'verified' && (bool) $kos->is_listed;
        abort_unless($isPublic || DB::table('kos_members')->where('kos_id', $kos->id)->where('user_id', $userId)->exists(), 404, 'Kos tidak ditemukan.');
        $kosId = $kos->id;

        $itemsQuery = DB::table('reviews as rv')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'rv.tenancy_id')
                    ->on('t.kos_id', '=', 'rv.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->where('rv.kos_id', $kosId)
            ->where('rv.is_visible', true)
            ->select([
                'rv.id',
                'u.name as author_name',
                'u.avatar_file',
                'rv.author_hidden',
                'rv.avatar_hidden',
                'rv.rating',
                'rv.comment',
                'rv.owner_reply',
                'rv.created_at',
                'rv.owner_reply_at',
            ])
            ->selectRaw('CASE WHEN ? > 0 AND t.user_id = ? THEN 1 ELSE 0 END AS is_mine', [$userId, $userId])
            ->selectRaw(
                'EXISTS(SELECT 1 FROM review_likes rl WHERE rl.review_id = rv.id AND rl.user_id = ?) AS liked_by_me',
                [$userId],
            )
            ->selectSub(
                DB::table('review_likes')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('review_likes.review_id', 'rv.id'),
                'like_count',
            );

        if ($rating >= 1 && $rating <= 5) {
            $itemsQuery->where('rv.rating', $rating);
        }

        if ($beforeId > 0) {
            $itemsQuery->where('rv.id', '<', $beforeId);
        }

        $items = $itemsQuery
            ->orderByDesc('rv.created_at')
            ->orderByDesc('rv.id')
            ->limit(3)
            ->get()
            ->map(static function (\stdClass $review): array {
                $authorName = (string) $review->author_name;
                $authorHidden = (bool) $review->author_hidden;
                $avatarFile = (string) ($review->avatar_file ?? '');

                if ($authorHidden) {
                    $authorName = self::maskName($authorName);
                }

                return [
                    'id' => (int) $review->id,
                    'author_name' => $authorName,
                    'author_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatarFile) === 1
                        ? '/api/public/avatars/'.$avatarFile
                        : null,
                    'author_hidden' => $authorHidden,
                    'avatar_hidden' => (bool) $review->avatar_hidden,
                    'rating' => (int) $review->rating,
                    'comment' => $review->comment,
                    'owner_reply' => $review->owner_reply,
                    'created_at' => (string) $review->created_at,
                    'owner_reply_at' => $review->owner_reply_at === null ? null : (string) $review->owner_reply_at,
                    'like_count' => (int) $review->like_count,
                    'is_mine' => (bool) $review->is_mine,
                    'liked_by_me' => (bool) $review->liked_by_me,
                ];
            })
            ->all();

        $distribution = DB::table('reviews')
            ->where('kos_id', $kosId)
            ->where('is_visible', true)
            ->select('rating')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('rating')
            ->get()
            ->mapWithKeys(static fn (\stdClass $bucket): array => [(int) $bucket->rating => (int) $bucket->count]);

        $reviewCount = (int) $distribution->sum();
        $weightedRating = 0;
        $ratingDistribution = [];

        foreach ([5, 4, 3, 2, 1] as $bucketRating) {
            $count = (int) ($distribution[$bucketRating] ?? 0);
            $weightedRating += $bucketRating * $count;
            $ratingDistribution[] = ['rating' => $bucketRating, 'count' => $count];
        }

        return [
            'items' => $items,
            'rating_distribution' => $ratingDistribution,
            'review_count' => $reviewCount,
            'average_rating' => $reviewCount === 0 ? 0 : $weightedRating / $reviewCount,
            ...$this->permissions((int) $kosId, $userId),
        ];
    }

    public function create(int $kosId, User $user, int $rating, ?string $comment, bool $authorHidden, bool $avatarHidden = false): int
    {
        $comment = trim((string) $comment);

        return DB::transaction(function () use ($kosId, $user, $rating, $comment, $authorHidden, $avatarHidden): int {
            $tenancy = DB::table('tenancies as t')
                ->leftJoin('reviews as rv', 'rv.tenancy_id', '=', 't.id')
                ->where('t.kos_id', $kosId)
                ->where('t.user_id', $user->id)
                ->where('t.status', 'active')
                ->whereNull('rv.id')
                ->orderByDesc('t.start_date')
                ->orderByDesc('t.id')
                ->lockForUpdate()
                ->first(['t.id']);

            abort_if($tenancy === null, 403, 'Ulasan hanya bisa dibuat oleh penghuni aktif yang belum mengulas.');

            try {
                return (int) DB::table('reviews')->insertGetId([
                    'kos_id' => $kosId,
                    'tenancy_id' => $tenancy->id,
                    'rating' => $rating,
                    'comment' => $comment === '' ? null : $comment,
                    'author_hidden' => $authorHidden,
                    'avatar_hidden' => $avatarHidden,
                    'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                abort(409, 'Masa sewa ini sudah memiliki ulasan.');
            }
        });
    }

    public function setAuthorHidden(int $kosId, int $reviewId, User $user, bool $hidden): void
    {
        $this->updateOwnReview($kosId, $reviewId, $user, ['author_hidden' => $hidden]);
    }

    public function setAvatarHidden(int $kosId, int $reviewId, User $user, bool $hidden): void
    {
        $this->updateOwnReview($kosId, $reviewId, $user, ['avatar_hidden' => $hidden]);
    }

    public function deleteOwnReview(int $kosId, int $reviewId, User $user): void
    {
        $isOwner = DB::table('reviews as rv')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'rv.tenancy_id')
                    ->on('t.kos_id', '=', 'rv.kos_id');
            })
            ->where('rv.id', $reviewId)
            ->where('rv.kos_id', $kosId)
            ->where('t.user_id', $user->id)
            ->exists();

        abort_unless($isOwner, 404, 'Ulasan tidak ditemukan.');

        DB::table('reviews')->where('id', $reviewId)->where('kos_id', $kosId)->delete();
    }

    public function like(int $kosId, int $reviewId, User $user): void
    {
        abort_unless($this->permissions($kosId, (int) $user->id)['can_like'], 403, 'Like hanya tersedia untuk pemilik dan penghuni kos ini.');
        abort_unless($this->visibleReviewExists($kosId, $reviewId), 404, 'Ulasan tidak ditemukan.');

        try {
            DB::table('review_likes')->insert([
                'review_id' => $reviewId,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Kamu sudah menyukai ulasan ini.');
        }
    }

    public function unlike(int $kosId, int $reviewId, User $user): void
    {
        abort_unless($this->permissions($kosId, (int) $user->id)['can_like'], 403, 'Like hanya tersedia untuk pemilik dan penghuni kos ini.');
        abort_unless($this->visibleReviewExists($kosId, $reviewId), 404, 'Ulasan tidak ditemukan.');

        DB::table('review_likes')
            ->where('review_id', $reviewId)
            ->where('user_id', $user->id)
            ->delete();
    }

    public function reply(int $kosId, int $reviewId, User $user, string $reply): void
    {
        abort_unless($this->isOwner($kosId, (int) $user->id), 403, 'Hanya pemilik kos yang dapat membalas ulasan.');

        $updated = DB::table('reviews')
            ->where('id', $reviewId)
            ->where('kos_id', $kosId)
            ->where('is_visible', true)
            ->whereNull('owner_reply')
            ->update([
                'owner_reply' => trim($reply),
                'owner_reply_at' => now(),
            ]);

        if ($updated === 0) {
            abort_unless($this->visibleReviewExists($kosId, $reviewId), 404, 'Ulasan tidak ditemukan.');
            abort(409, 'Ulasan ini sudah dibalas.');
        }
    }

    public function deleteReply(int $kosId, int $reviewId, User $user): void
    {
        abort_unless($this->isOwner($kosId, (int) $user->id), 403, 'Hanya pemilik kos yang dapat menghapus balasan.');

        $updated = DB::table('reviews')
            ->where('id', $reviewId)
            ->where('kos_id', $kosId)
            ->where('is_visible', true)
            ->whereNotNull('owner_reply')
            ->update(['owner_reply' => null, 'owner_reply_at' => null]);

        if ($updated === 0) {
            abort_unless($this->visibleReviewExists($kosId, $reviewId), 404, 'Ulasan tidak ditemukan.');
            abort(404, 'Balasan tidak ditemukan.');
        }
    }

    /**
     * @return array{can_review: bool, can_like: bool, can_reply: bool}
     */
    private function permissions(int $kosId, int $userId): array
    {
        if ($userId === 0) {
            return ['can_review' => false, 'can_like' => false, 'can_reply' => false];
        }

        $hasActiveUnreviewedTenancy = DB::table('tenancies as t')
            ->leftJoin('reviews as rv', 'rv.tenancy_id', '=', 't.id')
            ->where('t.kos_id', $kosId)
            ->where('t.user_id', $userId)
            ->where('t.status', 'active')
            ->whereNull('rv.id')
            ->exists();
        $isOwner = $this->isOwner($kosId, $userId);
        $isCurrentOrFormerResident = DB::table('tenancies')
            ->where('kos_id', $kosId)
            ->where('user_id', $userId)
            ->whereIn('status', ['active', 'ended'])
            ->exists();

        return [
            'can_review' => $hasActiveUnreviewedTenancy,
            'can_like' => $isOwner || $isCurrentOrFormerResident,
            'can_reply' => $isOwner,
        ];
    }

    private function isOwner(int $kosId, int $userId): bool
    {
        return DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $userId)
            ->where('role', 'owner')
            ->exists();
    }

    private function visibleReviewExists(int $kosId, int $reviewId): bool
    {
        return DB::table('reviews')
            ->where('id', $reviewId)
            ->where('kos_id', $kosId)
            ->where('is_visible', true)
            ->exists();
    }

    /**
     * @param  array<string, bool>  $attributes
     */
    private function updateOwnReview(int $kosId, int $reviewId, User $user, array $attributes): void
    {
        $isOwner = DB::table('reviews as rv')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'rv.tenancy_id')
                    ->on('t.kos_id', '=', 'rv.kos_id');
            })
            ->where('rv.id', $reviewId)
            ->where('rv.kos_id', $kosId)
            ->where('t.user_id', $user->id)
            ->exists();

        abort_unless($isOwner, 404, 'Ulasan tidak ditemukan.');

        DB::table('reviews')->where('id', $reviewId)->where('kos_id', $kosId)->update($attributes);
    }

    private static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(static function (string $part): string {
            $firstCharacter = mb_substr($part, 0, 1);
            $stars = max(3, mb_strlen($part) - 1);

            return $firstCharacter.str_repeat('*', $stars);
        }, $parts));
    }
}
