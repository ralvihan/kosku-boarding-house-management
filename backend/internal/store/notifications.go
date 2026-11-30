package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"unicode/utf8"
)

type Notification struct {
	ID        int64  `json:"id"`
	KosID     *int64 `json:"kos_id"`
	Type      string `json:"type"`
	Title     string `json:"title"`
	Body      string `json:"body"`
	Link      string `json:"link"`
	Qty       int    `json:"qty"`
	IsRead    bool   `json:"is_read"`
	CreatedAt string `json:"created_at"`
}

// Delivery = satu notifikasi yang baru dibuat untuk satu user, plus total belum dibaca user itu.
// Handler memakainya untuk push realtime.
type Delivery struct {
	UserID       int64
	Notification Notification
	Unread       int64
}

const notifCols = `id, kos_id, type, title, body, link, qty, is_read, created_at`

type rowScanner interface{ Scan(dest ...any) error }

func scanNotification(r rowScanner) (Notification, error) {
	var n Notification
	var kos sql.NullInt64
	if err := r.Scan(&n.ID, &kos, &n.Type, &n.Title, &n.Body, &n.Link, &n.Qty, &n.IsRead, &n.CreatedAt); err != nil {
		return n, err
	}
	if kos.Valid {
		n.KosID = &kos.Int64
	}
	return n, nil
}

func truncateRunes(s string, max int) string {
	s = strings.TrimSpace(s)
	if utf8.RuneCountInString(s) <= max {
		return s
	}
	r := []rune(s)
	return strings.TrimSpace(string(r[:max-1])) + "…"
}

func (s *Store) ListNotifications(ctx context.Context, userID int64, limit int, beforeCreatedAt string, beforeID int64) ([]Notification, int64, bool, error) {
	if limit < 1 {
		limit = 30
	}
	if limit > 100 {
		limit = 100
	}
	q := `SELECT ` + notifCols + ` FROM notifications WHERE user_id = ?`
	args := []any{userID}
	if beforeCreatedAt != "" && beforeID > 0 {
		q += ` AND (created_at < ? OR (created_at = ? AND id < ?))`
		args = append(args, beforeCreatedAt, beforeCreatedAt, beforeID)
	}
	q += ` ORDER BY created_at DESC, id DESC LIMIT ?`
	args = append(args, limit+1)
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, 0, false, err
	}
	defer rows.Close()
	out := []Notification{}
	for rows.Next() {
		n, err := scanNotification(rows)
		if err != nil {
			return nil, 0, false, err
		}
		out = append(out, n)
	}
	if err := rows.Err(); err != nil {
		return nil, 0, false, err
	}
	hasMore := len(out) > limit
	if hasMore {
		out = out[:limit]
	}
	unread, err := s.UnreadCount(ctx, userID)
	return out, unread, hasMore, err
}

func (s *Store) UnreadCount(ctx context.Context, userID int64) (int64, error) {
	return s.scalar(ctx, `SELECT COALESCE(SUM(qty), 0) FROM notifications WHERE user_id = ? AND is_read = 0`, userID)
}

func (s *Store) UnreadCountsByKos(ctx context.Context, userID int64) (map[int64]int64, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT kos_id, COALESCE(SUM(qty), 0)
		 FROM notifications
		 WHERE user_id = ? AND is_read = 0 AND kos_id IS NOT NULL
		 GROUP BY kos_id`, userID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	counts := make(map[int64]int64)
	for rows.Next() {
		var kosID, count int64
		if err := rows.Scan(&kosID, &count); err != nil {
			return nil, err
		}
		counts[kosID] = count
	}
	return counts, rows.Err()
}

func (s *Store) MarkNotificationRead(ctx context.Context, userID, id int64) error {
	_, err := s.DB.ExecContext(ctx, `UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?`, id, userID)
	return err
}

func (s *Store) MarkAllNotificationsRead(ctx context.Context, userID int64) error {
	_, err := s.DB.ExecContext(ctx, `UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0`, userID)
	return err
}

// MarkChatRead dipanggil saat user membuka obrolan sebuah kos.
func (s *Store) MarkChatRead(ctx context.Context, userID, kosID int64) error {
	_, err := s.DB.ExecContext(ctx,
		`UPDATE notifications SET is_read = 1 WHERE user_id = ? AND kos_id = ? AND type = 'chat' AND is_read = 0`,
		userID, kosID)
	return err
}

func (s *Store) MarkKosNotificationsRead(ctx context.Context, userID, kosID int64, types []string) error {
	allowed := map[string]bool{
		"chat": true, "announcement": true, "payment": true, "request": true, "adjustment": true,
	}
	args := []any{userID, kosID}
	placeholders := make([]string, 0, len(types))
	seen := make(map[string]bool, len(types))
	for _, typ := range types {
		if !allowed[typ] {
			return Invalid("jenis notifikasi tidak valid")
		}
		if seen[typ] {
			continue
		}
		seen[typ] = true
		placeholders = append(placeholders, "?")
		args = append(args, typ)
	}
	if len(placeholders) == 0 {
		return Invalid("jenis notifikasi wajib diisi")
	}
	_, err := s.DB.ExecContext(ctx,
		`UPDATE notifications SET is_read = 1 WHERE user_id = ? AND kos_id = ? AND is_read = 0 AND type IN (`+
			strings.Join(placeholders, ",")+`)`, args...)
	return err
}

// kosAudience = semua yang boleh ada di kos itu: pemilik, pengelola, dan penghuni yang sewanya aktif.
func kosAudienceTx(ctx context.Context, tx *sql.Tx, kosID, exceptUserID int64) ([]int64, error) {
	rows, err := tx.QueryContext(ctx,
		`SELECT m.user_id FROM kos_members m
		 WHERE m.kos_id = ? AND m.user_id <> ?
		   AND (m.role IN ('owner','manager')
		        OR EXISTS (SELECT 1 FROM tenancies t
		                   WHERE t.kos_id = m.kos_id AND t.user_id = m.user_id AND t.status = 'active'))`,
		kosID, exceptUserID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var ids []int64
	for rows.Next() {
		var id int64
		if err := rows.Scan(&id); err != nil {
			return nil, err
		}
		ids = append(ids, id)
	}
	return ids, rows.Err()
}

func kosStaffAudienceTx(ctx context.Context, tx *sql.Tx, kosID, exceptUserID int64) ([]int64, error) {
	rows, err := tx.QueryContext(ctx,
		`SELECT user_id FROM kos_members
		 WHERE kos_id = ? AND user_id <> ? AND role IN ('owner', 'manager')`,
		kosID, exceptUserID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var ids []int64
	for rows.Next() {
		var id int64
		if err := rows.Scan(&id); err != nil {
			return nil, err
		}
		ids = append(ids, id)
	}
	return ids, rows.Err()
}

func insertNotificationTx(ctx context.Context, tx *sql.Tx, userID, kosID int64, typ, title, body, link string) (Notification, error) {
	res, err := tx.ExecContext(ctx,
		`INSERT INTO notifications (user_id, kos_id, type, title, body, link) VALUES (?, ?, ?, ?, ?, ?)`,
		userID, kosID, typ, title, body, link)
	if err != nil {
		return Notification{}, err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return Notification{}, err
	}
	return scanNotification(tx.QueryRowContext(ctx, `SELECT `+notifCols+` FROM notifications WHERE id = ?`, id))
}

// upsertChatNotificationTx menggabungkan chat yang belum dibaca dari kos yang sama jadi satu baris
// (qty naik), supaya daftar notifikasi tidak banjir dan angka merah tetap = jumlah pesan baru.
func upsertChatNotificationTx(ctx context.Context, tx *sql.Tx, userID, kosID int64, title, body, link string) (Notification, error) {
	var id int64
	err := tx.QueryRowContext(ctx,
		`SELECT id FROM notifications
		 WHERE user_id = ? AND kos_id = ? AND type = 'chat' AND is_read = 0
		 ORDER BY id DESC LIMIT 1 FOR UPDATE`, userID, kosID).Scan(&id)
	if errors.Is(err, sql.ErrNoRows) {
		return insertNotificationTx(ctx, tx, userID, kosID, "chat", title, body, link)
	}
	if err != nil {
		return Notification{}, err
	}
	if _, err := tx.ExecContext(ctx,
		`UPDATE notifications SET title = ?, body = ?, qty = qty + 1, created_at = NOW() WHERE id = ?`,
		title, body, id); err != nil {
		return Notification{}, err
	}
	return scanNotification(tx.QueryRowContext(ctx, `SELECT `+notifCols+` FROM notifications WHERE id = ?`, id))
}

// NotifyKosMembers membuat notifikasi biasa (mis. pengumuman) untuk seluruh anggota aktif kos
// kecuali pengirimnya. Bisa dipakai fitur lain: panggil dari handler, lalu publishDeliveries.
func (s *Store) NotifyKosMembers(ctx context.Context, kosID, exceptUserID int64, typ, titlePrefix, body, link string) ([]Delivery, error) {
	return s.notifyKosAudience(ctx, kosID, exceptUserID, typ, titlePrefix, body, link, false)
}

func (s *Store) NotifyKosStaff(ctx context.Context, kosID, exceptUserID int64, typ, titlePrefix, body, link string) ([]Delivery, error) {
	return s.notifyKosAudience(ctx, kosID, exceptUserID, typ, titlePrefix, body, link, true)
}

func (s *Store) NotifySuperAdmins(ctx context.Context, title, body, link string) ([]Delivery, error) {
	var out []Delivery
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		rows, err := tx.QueryContext(ctx, `SELECT id FROM users WHERE is_super_admin = 1`)
		if err != nil {
			return err
		}
		var ids []int64
		for rows.Next() {
			var id int64
			if err := rows.Scan(&id); err != nil {
				rows.Close()
				return err
			}
			ids = append(ids, id)
		}
		if err := rows.Err(); err != nil {
			rows.Close()
			return err
		}
		if err := rows.Close(); err != nil {
			return err
		}

		for _, userID := range ids {
			res, err := tx.ExecContext(ctx,
				`INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, 'request', ?, ?, ?)`,
				userID, truncateRunes(title, 190), truncateRunes(body, 255), truncateRunes(link, 255))
			if err != nil {
				return err
			}
			id, err := res.LastInsertId()
			if err != nil {
				return err
			}
			n, err := scanNotification(tx.QueryRowContext(ctx, `SELECT `+notifCols+` FROM notifications WHERE id = ?`, id))
			if err != nil {
				return err
			}
			var unread int64
			if err := tx.QueryRowContext(ctx,
				`SELECT COALESCE(SUM(qty), 0) FROM notifications WHERE user_id = ? AND is_read = 0`, userID).Scan(&unread); err != nil {
				return err
			}
			out = append(out, Delivery{UserID: userID, Notification: n, Unread: unread})
		}
		return nil
	})
	return out, err
}

func (s *Store) notifyKosAudience(ctx context.Context, kosID, exceptUserID int64, typ, titlePrefix, body, link string, staffOnly bool) ([]Delivery, error) {
	var out []Delivery
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var kosName string
		if err := tx.QueryRowContext(ctx, `SELECT name FROM kos WHERE id = ?`, kosID).Scan(&kosName); err != nil {
			return err
		}
		var ids []int64
		var err error
		if staffOnly {
			ids, err = kosStaffAudienceTx(ctx, tx, kosID, exceptUserID)
		} else {
			ids, err = kosAudienceTx(ctx, tx, kosID, exceptUserID)
		}
		if err != nil {
			return err
		}
		title := truncateRunes(titlePrefix+" · "+kosName, 190)
		body = truncateRunes(body, 200)
		for _, uid := range ids {
			n, err := insertNotificationTx(ctx, tx, uid, kosID, typ, title, body, link)
			if err != nil {
				return err
			}
			var unread int64
			if err := tx.QueryRowContext(ctx,
				`SELECT COALESCE(SUM(qty), 0) FROM notifications WHERE user_id = ? AND is_read = 0`, uid).Scan(&unread); err != nil {
				return err
			}
			out = append(out, Delivery{UserID: uid, Notification: n, Unread: unread})
		}
		return nil
	})
	return out, err
}
