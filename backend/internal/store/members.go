package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
)

type Member struct {
	UserID    int64   `json:"user_id"`
	Name      string  `json:"name"`
	AvatarURL *string `json:"avatar_url"`
	Email     string  `json:"email"`
	Phone     *string `json:"phone"`
	Role      string  `json:"role"`
}

func (s *Store) ListMembers(ctx context.Context, kosID int64) ([]Member, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT u.id, u.name, u.avatar_file, u.email, u.phone, m.role
		 FROM kos_members m JOIN users u ON u.id = m.user_id
		 WHERE m.kos_id = ? AND m.role IN ('owner','manager')
		 ORDER BY FIELD(m.role,'owner','manager'), u.name`, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Member{}
	for rows.Next() {
		var m Member
		var avatarFile sql.NullString
		if err := rows.Scan(&m.UserID, &m.Name, &avatarFile, &m.Email, &m.Phone, &m.Role); err != nil {
			return nil, err
		}
		m.AvatarURL = avatarURL(avatarFile)
		out = append(out, m)
	}
	return out, rows.Err()
}

func (s *Store) RemoveManager(ctx context.Context, kosID, userID int64) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var role string
		err := tx.QueryRowContext(ctx,
			`SELECT role FROM kos_members WHERE kos_id = ? AND user_id = ? FOR UPDATE`,
			kosID, userID).Scan(&role)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("anggota tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if role != "manager" {
			return Conflict("hanya pengelola yang bisa dikeluarkan dari halaman ini")
		}
		_, err = tx.ExecContext(ctx,
			`DELETE FROM kos_members WHERE kos_id = ? AND user_id = ? AND role = 'manager'`,
			kosID, userID)
		return err
	})
}

// CreateManagerInvite membuat kode undangan pengelola (berlaku 7 hari).
func (s *Store) CreateManagerInvite(ctx context.Context, kosID, createdBy int64) (string, error) {
	code := strings.ToUpper(randHex(5))
	_, err := s.DB.ExecContext(ctx,
		`INSERT INTO kos_invites (kos_id, code, role, created_by, expires_at)
		 VALUES (?, ?, 'manager', ?, DATE_ADD(NOW(), INTERVAL 7 DAY))`, kosID, code, createdBy)
	return code, err
}

func (s *Store) AcceptInvite(ctx context.Context, userID int64, code string) (int64, error) {
	var kosID int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var inviteID int64
		var role string
		err := tx.QueryRowContext(ctx,
			`SELECT id, kos_id, role FROM kos_invites
			 WHERE code = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE`,
			strings.ToUpper(strings.TrimSpace(code))).Scan(&inviteID, &kosID, &role)
		if errors.Is(err, sql.ErrNoRows) {
			return Invalid("kode undangan tidak valid atau sudah kedaluwarsa")
		}
		if err != nil {
			return err
		}
		if _, err := tx.ExecContext(ctx,
			`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, ?)`, kosID, userID, role); err != nil {
			if isDup(err) {
				return Conflict("kamu sudah terdaftar di kos ini")
			}
			return err
		}
		_, err = tx.ExecContext(ctx, `UPDATE kos_invites SET used_by = ?, used_at = NOW() WHERE id = ?`, userID, inviteID)
		return err
	})
	return kosID, err
}
