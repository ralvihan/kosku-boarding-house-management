package store

import (
	"context"
	"database/sql"
	"fmt"
	"strings"
	"unicode/utf8"
)

const maxChatBody = 2000

type ChatMessage struct {
	ID              int64   `json:"id"`
	KosID           int64   `json:"kos_id"`
	SenderID        int64   `json:"sender_id"`
	SenderName      string  `json:"sender_name"`
	SenderAvatarURL *string `json:"sender_avatar_url"`
	SenderRole      string  `json:"sender_role"`
	Body            string  `json:"body"`
	CreatedAt       string  `json:"created_at"`
}

// CanChat: pemilik & pengelola selalu boleh; penghuni hanya selama sewanya aktif.
// (Keanggotaan kos sudah dijaga KosScope, jadi kos lain otomatis tertutup.)
func (s *Store) CanChat(ctx context.Context, kosID, userID int64, role string) (bool, error) {
	switch role {
	case "owner", "manager":
		return true, nil
	case "resident":
		n, err := s.scalar(ctx,
			`SELECT COUNT(*) FROM tenancies WHERE kos_id = ? AND user_id = ? AND status = 'active'`, kosID, userID)
		return n > 0, err
	}
	return false, nil
}

// ListChat: tanpa parameter = pesan terbaru; beforeID = riwayat lebih lama; afterID = yang baru setelah id itu.
// Hasil selalu urut dari lama ke baru.
func (s *Store) ListChat(ctx context.Context, kosID, beforeID, afterID int64, limit int) ([]ChatMessage, error) {
	q := `SELECT c.id, c.kos_id, c.sender_id, u.name, u.avatar_file, COALESCE(m.role, ''), c.body, c.created_at
	      FROM chat_messages c
	      JOIN users u ON u.id = c.sender_id
	      LEFT JOIN kos_members m ON m.kos_id = c.kos_id AND m.user_id = c.sender_id
	      WHERE c.kos_id = ?`
	args := []any{kosID}
	asc := false
	switch {
	case afterID > 0:
		q += ` AND c.id > ? ORDER BY c.id ASC LIMIT ?`
		args = append(args, afterID, limit)
		asc = true
	case beforeID > 0:
		q += ` AND c.id < ? ORDER BY c.id DESC LIMIT ?`
		args = append(args, beforeID, limit)
	default:
		q += ` ORDER BY c.id DESC LIMIT ?`
		args = append(args, limit)
	}
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []ChatMessage{}
	for rows.Next() {
		var m ChatMessage
		var avatarFile sql.NullString
		if err := rows.Scan(&m.ID, &m.KosID, &m.SenderID, &m.SenderName, &avatarFile, &m.SenderRole, &m.Body, &m.CreatedAt); err != nil {
			return nil, err
		}
		m.SenderAvatarURL = avatarURL(avatarFile)
		out = append(out, m)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	if !asc {
		for i, j := 0, len(out)-1; i < j; i, j = i+1, j-1 {
			out[i], out[j] = out[j], out[i]
		}
	}
	return out, nil
}

// PostChat menyimpan pesan, lalu membuat/menaikkan notifikasi chat untuk semua anggota lain kos itu.
func (s *Store) PostChat(ctx context.Context, kosID, senderID int64, body string) (ChatMessage, []Delivery, error) {
	body = strings.TrimSpace(body)
	if body == "" {
		return ChatMessage{}, nil, Invalid("pesan tidak boleh kosong")
	}
	if utf8.RuneCountInString(body) > maxChatBody {
		return ChatMessage{}, nil, Invalid("pesan terlalu panjang (maksimal 2000 karakter)")
	}
	var msg ChatMessage
	var deliveries []Delivery
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		res, err := tx.ExecContext(ctx,
			`INSERT INTO chat_messages (kos_id, sender_id, body) VALUES (?, ?, ?)`, kosID, senderID, body)
		if err != nil {
			return err
		}
		id, err := res.LastInsertId()
		if err != nil {
			return err
		}
		var kosName string
		var avatarFile sql.NullString
		err = tx.QueryRowContext(ctx,
			`SELECT c.id, c.kos_id, c.sender_id, u.name, u.avatar_file, COALESCE(m.role, ''), c.body, c.created_at, k.name
			 FROM chat_messages c
			 JOIN users u ON u.id = c.sender_id
			 JOIN kos k ON k.id = c.kos_id
			 LEFT JOIN kos_members m ON m.kos_id = c.kos_id AND m.user_id = c.sender_id
			 WHERE c.id = ?`, id).
			Scan(&msg.ID, &msg.KosID, &msg.SenderID, &msg.SenderName, &avatarFile, &msg.SenderRole, &msg.Body, &msg.CreatedAt, &kosName)
		if err != nil {
			return err
		}
		msg.SenderAvatarURL = avatarURL(avatarFile)
		ids, err := kosAudienceTx(ctx, tx, kosID, senderID)
		if err != nil {
			return err
		}
		title := truncateRunes("Obrolan · "+kosName, 190)
		preview := truncateRunes(msg.SenderName+": "+body, 200)
		link := fmt.Sprintf("/kos/%d/chat", kosID)
		for _, uid := range ids {
			n, err := upsertChatNotificationTx(ctx, tx, uid, kosID, title, preview, link)
			if err != nil {
				return err
			}
			var unread int64
			if err := tx.QueryRowContext(ctx,
				`SELECT COALESCE(SUM(qty), 0) FROM notifications WHERE user_id = ? AND is_read = 0`, uid).Scan(&unread); err != nil {
				return err
			}
			deliveries = append(deliveries, Delivery{UserID: uid, Notification: n, Unread: unread})
		}
		return nil
	})
	return msg, deliveries, err
}
