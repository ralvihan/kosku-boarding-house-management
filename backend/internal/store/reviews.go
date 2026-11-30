package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"unicode/utf8"
)

const publicReviewLimit = 3

type Review struct {
	ID              int64   `json:"id"`
	AuthorName      string  `json:"author_name"`
	AuthorAvatarURL *string `json:"author_avatar_url"`
	AuthorHidden    bool    `json:"author_hidden"`
	AvatarHidden    bool    `json:"avatar_hidden"`
	Rating          int     `json:"rating"`
	Comment         *string `json:"comment"`
	OwnerReply      *string `json:"owner_reply"`
	CreatedAt       string  `json:"created_at"`
	OwnerReplyAt    *string `json:"owner_reply_at"`
	LikeCount       int64   `json:"like_count"`
	IsMine          bool    `json:"is_mine"`
	LikedByMe       bool    `json:"liked_by_me"`
}

type RatingBucket struct {
	Rating int   `json:"rating"`
	Count  int64 `json:"count"`
}

type ReviewList struct {
	Items              []Review       `json:"items"`
	RatingDistribution []RatingBucket `json:"rating_distribution"`
	ReviewCount        int64          `json:"review_count"`
	AverageRating      float64        `json:"average_rating"`
	CanReview          bool           `json:"can_review"`
	CanLike            bool           `json:"can_like"`
	CanReply           bool           `json:"can_reply"`
}

type ReviewPermissions struct {
	CanReview bool `json:"can_review"`
	CanLike   bool `json:"can_like"`
	CanReply  bool `json:"can_reply"`
}

func (s *Store) PublicReviewsBySlug(ctx context.Context, slug string, userID int64, rating int, beforeID int64) (ReviewList, error) {
	var kosID int64
	err := s.DB.QueryRowContext(ctx,
		`SELECT id FROM kos WHERE slug = ? AND status = 'verified' AND is_listed = 1`, slug).Scan(&kosID)
	if errors.Is(err, sql.ErrNoRows) {
		return ReviewList{}, NotFound("kos tidak ditemukan")
	}
	if err != nil {
		return ReviewList{}, err
	}

	result := ReviewList{
		Items:              []Review{},
		RatingDistribution: []RatingBucket{{Rating: 5}, {Rating: 4}, {Rating: 3}, {Rating: 2}, {Rating: 1}},
	}
	q := `SELECT rv.id, u.name, u.avatar_file, rv.author_hidden, rv.avatar_hidden, rv.rating, rv.comment, rv.owner_reply,
	        DATE_FORMAT(rv.created_at, '%Y-%m-%d %H:%i:%s'),
	        DATE_FORMAT(rv.owner_reply_at, '%Y-%m-%d %H:%i:%s'),
	        (SELECT COUNT(*) FROM review_likes rl WHERE rl.review_id = rv.id),
	        CASE WHEN ? > 0 AND t.user_id = ? THEN 1 ELSE 0 END,
	        EXISTS(SELECT 1 FROM review_likes rl WHERE rl.review_id = rv.id AND rl.user_id = ?)
	 FROM reviews rv
	 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
	 JOIN users u ON u.id = t.user_id
	 WHERE rv.kos_id = ? AND rv.is_visible = 1`
	args := []any{userID, userID, userID, kosID}
	if rating >= 1 && rating <= 5 {
		q += ` AND rv.rating = ?`
		args = append(args, rating)
	}
	if beforeID > 0 {
		q += ` AND rv.id < ?`
		args = append(args, beforeID)
	}
	q += ` ORDER BY rv.created_at DESC, rv.id DESC LIMIT ?`
	args = append(args, publicReviewLimit)
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return ReviewList{}, err
	}
	for rows.Next() {
		var review Review
		var avatarFile sql.NullString
		if err := rows.Scan(&review.ID, &review.AuthorName, &avatarFile, &review.AuthorHidden, &review.AvatarHidden, &review.Rating,
			&review.Comment, &review.OwnerReply, &review.CreatedAt, &review.OwnerReplyAt,
			&review.LikeCount, &review.IsMine, &review.LikedByMe); err != nil {
			rows.Close()
			return ReviewList{}, err
		}
		if review.AuthorHidden {
			review.AuthorName = maskedName(review.AuthorName)
		}
		if avatarFile.Valid && avatarFile.String != "" {
			avatarURL := "/api/public/avatars/" + avatarFile.String
			review.AuthorAvatarURL = &avatarURL
		}
		result.Items = append(result.Items, review)
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return ReviewList{}, err
	}
	if err := rows.Close(); err != nil {
		return ReviewList{}, err
	}

	distributionRows, err := s.DB.QueryContext(ctx,
		`SELECT rating, COUNT(*) FROM reviews WHERE kos_id = ? AND is_visible = 1 GROUP BY rating`, kosID)
	if err != nil {
		return ReviewList{}, err
	}
	counts := make(map[int]int64, 5)
	for distributionRows.Next() {
		var rating int
		var count int64
		if err := distributionRows.Scan(&rating, &count); err != nil {
			distributionRows.Close()
			return ReviewList{}, err
		}
		counts[rating] = count
		result.ReviewCount += count
		result.AverageRating += float64(rating) * float64(count)
	}
	if err := distributionRows.Err(); err != nil {
		distributionRows.Close()
		return ReviewList{}, err
	}
	if err := distributionRows.Close(); err != nil {
		return ReviewList{}, err
	}
	for i := range result.RatingDistribution {
		result.RatingDistribution[i].Count = counts[result.RatingDistribution[i].Rating]
	}
	if result.ReviewCount > 0 {
		result.AverageRating /= float64(result.ReviewCount)
	}

	permissions, err := s.ReviewPermissions(ctx, kosID, userID)
	if err != nil {
		return ReviewList{}, err
	}
	result.CanReview = permissions.CanReview
	result.CanLike = permissions.CanLike
	result.CanReply = permissions.CanReply
	return result, nil
}

func (s *Store) ReviewPermissions(ctx context.Context, kosID, userID int64) (ReviewPermissions, error) {
	if userID == 0 {
		return ReviewPermissions{}, nil
	}
	var permissions ReviewPermissions
	err := s.DB.QueryRowContext(ctx,
		`SELECT
		   EXISTS(SELECT 1 FROM tenancies t
		          LEFT JOIN reviews rv ON rv.tenancy_id = t.id
		          WHERE t.kos_id = ? AND t.user_id = ? AND t.status = 'active' AND rv.id IS NULL),
		   EXISTS(SELECT 1 FROM kos_members km
		          WHERE km.kos_id = ? AND km.user_id = ? AND km.role = 'owner')
		     OR EXISTS(SELECT 1 FROM tenancies t
		               WHERE t.kos_id = ? AND t.user_id = ? AND t.status IN ('active', 'ended')),
		   EXISTS(SELECT 1 FROM kos_members km
		          WHERE km.kos_id = ? AND km.user_id = ? AND km.role = 'owner')`,
		kosID, userID, kosID, userID, kosID, userID, kosID, userID).
		Scan(&permissions.CanReview, &permissions.CanLike, &permissions.CanReply)
	return permissions, err
}

func (s *Store) CreateReview(ctx context.Context, kosID, userID int64, rating int, comment string, authorHidden bool) (int64, error) {
	if rating < 1 || rating > 5 {
		return 0, Invalid("rating harus antara 1 sampai 5")
	}
	comment = strings.TrimSpace(comment)
	if utf8.RuneCountInString(comment) > 2000 {
		return 0, Invalid("ulasan maksimal 2000 karakter")
	}

	var reviewID int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var tenancyID int64
		err := tx.QueryRowContext(ctx,
			`SELECT t.id FROM tenancies t
			 LEFT JOIN reviews rv ON rv.tenancy_id = t.id
			 WHERE t.kos_id = ? AND t.user_id = ? AND t.status = 'active' AND rv.id IS NULL
			 ORDER BY t.start_date DESC, t.id DESC LIMIT 1 FOR UPDATE`, kosID, userID).Scan(&tenancyID)
		if errors.Is(err, sql.ErrNoRows) {
			return Forbidden("ulasan hanya bisa dibuat oleh penghuni aktif yang belum mengulas")
		}
		if err != nil {
			return err
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO reviews (kos_id, tenancy_id, rating, comment, author_hidden)
			 VALUES (?, ?, ?, ?, ?)`, kosID, tenancyID, rating, nullStr(comment), authorHidden)
		if err != nil {
			if isDup(err) {
				return Conflict("masa sewa ini sudah memiliki ulasan")
			}
			return err
		}
		reviewID, err = res.LastInsertId()
		return err
	})
	return reviewID, err
}

func (s *Store) SetReviewAuthorHidden(ctx context.Context, kosID, userID, reviewID int64, hidden bool) error {
	res, err := s.DB.ExecContext(ctx,
		`UPDATE reviews rv
		 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
		 SET rv.author_hidden = ?
		 WHERE rv.id = ? AND rv.kos_id = ? AND t.user_id = ?`,
		hidden, reviewID, kosID, userID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var exists bool
		if err := s.DB.QueryRowContext(ctx,
			`SELECT EXISTS(SELECT 1 FROM reviews rv
			 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
			 WHERE rv.id = ? AND rv.kos_id = ? AND t.user_id = ?)`,
			reviewID, kosID, userID).Scan(&exists); err != nil {
			return err
		}
		if !exists {
			return NotFound("ulasan tidak ditemukan")
		}
	}
	return nil
}

func (s *Store) SetReviewAvatarHidden(ctx context.Context, kosID, userID, reviewID int64, hidden bool) error {
	res, err := s.DB.ExecContext(ctx,
		`UPDATE reviews rv
		 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
		 SET rv.avatar_hidden = ?
		 WHERE rv.id = ? AND rv.kos_id = ? AND t.user_id = ?`,
		hidden, reviewID, kosID, userID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var exists bool
		if err := s.DB.QueryRowContext(ctx,
			`SELECT EXISTS(SELECT 1 FROM reviews rv
			 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
			 WHERE rv.id = ? AND rv.kos_id = ? AND t.user_id = ?)`,
			reviewID, kosID, userID).Scan(&exists); err != nil {
			return err
		}
		if !exists {
			return NotFound("ulasan tidak ditemukan")
		}
	}
	return nil
}

func (s *Store) DeleteReview(ctx context.Context, kosID, userID, reviewID int64) error {
	res, err := s.DB.ExecContext(ctx,
		`DELETE rv FROM reviews rv
		 JOIN tenancies t ON t.id = rv.tenancy_id AND t.kos_id = rv.kos_id
		 WHERE rv.id = ? AND rv.kos_id = ? AND t.user_id = ?`,
		reviewID, kosID, userID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		return NotFound("ulasan tidak ditemukan")
	}
	return nil
}

func (s *Store) CreateReviewLike(ctx context.Context, kosID, userID, reviewID int64) error {
	permissions, err := s.ReviewPermissions(ctx, kosID, userID)
	if err != nil {
		return err
	}
	if !permissions.CanLike {
		return Forbidden("like hanya tersedia untuk pemilik dan penghuni kos ini")
	}
	res, err := s.DB.ExecContext(ctx,
		`INSERT INTO review_likes (review_id, user_id)
		 SELECT rv.id, ? FROM reviews rv
		 WHERE rv.id = ? AND rv.kos_id = ? AND rv.is_visible = 1`,
		userID, reviewID, kosID)
	if err != nil {
		if isDup(err) {
			return Conflict("kamu sudah menyukai ulasan ini")
		}
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		return NotFound("ulasan tidak ditemukan")
	}
	return nil
}

func (s *Store) DeleteReviewLike(ctx context.Context, kosID, userID, reviewID int64) error {
	permissions, err := s.ReviewPermissions(ctx, kosID, userID)
	if err != nil {
		return err
	}
	if !permissions.CanLike {
		return Forbidden("like hanya tersedia untuk pemilik dan penghuni kos ini")
	}
	var exists bool
	if err := s.DB.QueryRowContext(ctx,
		`SELECT EXISTS(SELECT 1 FROM reviews WHERE id = ? AND kos_id = ? AND is_visible = 1)`,
		reviewID, kosID).Scan(&exists); err != nil {
		return err
	}
	if !exists {
		return NotFound("ulasan tidak ditemukan")
	}
	_, err = s.DB.ExecContext(ctx,
		`DELETE rl FROM review_likes rl
		 JOIN reviews rv ON rv.id = rl.review_id
		 WHERE rv.id = ? AND rv.kos_id = ? AND rv.is_visible = 1 AND rl.user_id = ?`,
		reviewID, kosID, userID)
	return err
}

func (s *Store) CreateReviewReply(ctx context.Context, kosID, reviewID int64, reply string) error {
	reply = strings.TrimSpace(reply)
	if reply == "" || utf8.RuneCountInString(reply) > 2000 {
		return Invalid("balasan wajib diisi dan maksimal 2000 karakter")
	}
	res, err := s.DB.ExecContext(ctx,
		`UPDATE reviews SET owner_reply = ?, owner_reply_at = CURRENT_TIMESTAMP
		 WHERE id = ? AND kos_id = ? AND is_visible = 1 AND owner_reply IS NULL`,
		reply, reviewID, kosID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var exists, hasReply bool
		if err := s.DB.QueryRowContext(ctx,
			`SELECT EXISTS(SELECT 1 FROM reviews WHERE id = ? AND kos_id = ? AND is_visible = 1),
			        EXISTS(SELECT 1 FROM reviews WHERE id = ? AND kos_id = ? AND is_visible = 1 AND owner_reply IS NOT NULL)`,
			reviewID, kosID, reviewID, kosID).Scan(&exists, &hasReply); err != nil {
			return err
		}
		if !exists {
			return NotFound("ulasan tidak ditemukan")
		}
		if hasReply {
			return Conflict("ulasan ini sudah dibalas")
		}
	}
	return nil
}

func (s *Store) DeleteReviewReply(ctx context.Context, kosID, reviewID int64) error {
	res, err := s.DB.ExecContext(ctx,
		`UPDATE reviews SET owner_reply = NULL, owner_reply_at = NULL
		 WHERE id = ? AND kos_id = ? AND is_visible = 1 AND owner_reply IS NOT NULL`,
		reviewID, kosID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var exists, hasReply bool
		if err := s.DB.QueryRowContext(ctx,
			`SELECT EXISTS(SELECT 1 FROM reviews WHERE id = ? AND kos_id = ? AND is_visible = 1),
			        EXISTS(SELECT 1 FROM reviews WHERE id = ? AND kos_id = ? AND is_visible = 1 AND owner_reply IS NOT NULL)`,
			reviewID, kosID, reviewID, kosID).Scan(&exists, &hasReply); err != nil {
			return err
		}
		if !exists {
			return NotFound("ulasan tidak ditemukan")
		}
		if !hasReply {
			return NotFound("balasan tidak ditemukan")
		}
	}
	return nil
}
