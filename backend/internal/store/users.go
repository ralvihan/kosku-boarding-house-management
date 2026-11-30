package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
)

type User struct {
	ID           int64   `json:"id"`
	Name         string  `json:"name"`
	Email        string  `json:"email"`
	Phone        *string `json:"phone"`
	AvatarFile   string  `json:"-"`
	AvatarURL    string  `json:"avatar_url,omitempty"`
	IsSuperAdmin bool    `json:"is_super_admin"`
}

func (s *Store) CreateUser(ctx context.Context, name, email, phone, passwordHash string) (int64, error) {
	res, err := s.DB.ExecContext(ctx,
		`INSERT INTO users (name, email, phone, password_hash) VALUES (?, ?, ?, ?)`,
		strings.TrimSpace(name), strings.ToLower(strings.TrimSpace(email)), nullStr(phone), passwordHash)
	if err != nil {
		if isDup(err) {
			return 0, Conflict("email sudah terdaftar")
		}
		return 0, err
	}
	return res.LastInsertId()
}

// UserByEmail mengembalikan user beserta hash password-nya.
func (s *Store) UserByEmail(ctx context.Context, email string) (User, string, error) {
	var u User
	var hash string
	var avatarFile sql.NullString
	err := s.DB.QueryRowContext(ctx,
		`SELECT id, name, email, phone, avatar_file, is_super_admin, password_hash FROM users WHERE email = ?`,
		strings.ToLower(strings.TrimSpace(email))).
		Scan(&u.ID, &u.Name, &u.Email, &u.Phone, &avatarFile, &u.IsSuperAdmin, &hash)
	if errors.Is(err, sql.ErrNoRows) {
		return u, "", NotFound("pengguna tidak ditemukan")
	}
	u.AvatarFile = avatarFile.String
	u.setAvatarURL()
	return u, hash, err
}

func (s *Store) UserByID(ctx context.Context, id int64) (User, error) {
	var u User
	var avatarFile sql.NullString
	err := s.DB.QueryRowContext(ctx,
		`SELECT id, name, email, phone, avatar_file, is_super_admin FROM users WHERE id = ?`, id).
		Scan(&u.ID, &u.Name, &u.Email, &u.Phone, &avatarFile, &u.IsSuperAdmin)
	if errors.Is(err, sql.ErrNoRows) {
		return u, NotFound("pengguna tidak ditemukan")
	}
	u.AvatarFile = avatarFile.String
	u.setAvatarURL()
	return u, err
}

func (u *User) setAvatarURL() {
	if u.AvatarFile != "" {
		u.AvatarURL = "/api/public/avatars/" + u.AvatarFile
	}
}

func avatarURL(file sql.NullString) *string {
	if !file.Valid || file.String == "" {
		return nil
	}
	url := "/api/public/avatars/" + file.String
	return &url
}

func (s *Store) UpdateUserProfile(ctx context.Context, id int64, name, phone string) error {
	_, err := s.DB.ExecContext(ctx,
		`UPDATE users SET name = ?, phone = ? WHERE id = ?`,
		strings.TrimSpace(name), nullStr(phone), id)
	return err
}

func (s *Store) PasswordHashByID(ctx context.Context, id int64) (string, error) {
	var hash string
	err := s.DB.QueryRowContext(ctx, `SELECT password_hash FROM users WHERE id = ?`, id).Scan(&hash)
	if errors.Is(err, sql.ErrNoRows) {
		return "", NotFound("pengguna tidak ditemukan")
	}
	return hash, err
}

func (s *Store) UpdateUserPassword(ctx context.Context, id int64, passwordHash string) error {
	_, err := s.DB.ExecContext(ctx, `UPDATE users SET password_hash = ? WHERE id = ?`, passwordHash, id)
	return err
}

func (s *Store) SetUserAvatar(ctx context.Context, id int64, file string) (string, error) {
	var previous sql.NullString
	err := s.DB.QueryRowContext(ctx, `SELECT avatar_file FROM users WHERE id = ?`, id).Scan(&previous)
	if errors.Is(err, sql.ErrNoRows) {
		return "", NotFound("pengguna tidak ditemukan")
	}
	if err != nil {
		return "", err
	}
	if _, err := s.DB.ExecContext(ctx, `UPDATE users SET avatar_file = ? WHERE id = ?`, file, id); err != nil {
		return "", err
	}
	return previous.String, nil
}

func (s *Store) SaveRefreshToken(ctx context.Context, userID int64, tokenHash string, ttlSeconds int64) error {
	_, err := s.DB.ExecContext(ctx,
		`INSERT INTO refresh_tokens (user_id, token_hash, expires_at)
		 VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))`, userID, tokenHash, ttlSeconds)
	return err
}

// ConsumeRefreshToken memvalidasi lalu langsung mencabut token (rotasi sekali pakai).
func (s *Store) ConsumeRefreshToken(ctx context.Context, tokenHash string) (int64, error) {
	var userID int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		err := tx.QueryRowContext(ctx,
			`SELECT user_id FROM refresh_tokens
			 WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > NOW() FOR UPDATE`, tokenHash).Scan(&userID)
		if errors.Is(err, sql.ErrNoRows) {
			return Unauthorized("sesi tidak valid, silakan login ulang")
		}
		if err != nil {
			return err
		}
		_, err = tx.ExecContext(ctx, `UPDATE refresh_tokens SET revoked_at = NOW() WHERE token_hash = ?`, tokenHash)
		return err
	})
	return userID, err
}

func (s *Store) RevokeRefreshToken(ctx context.Context, tokenHash string) error {
	_, err := s.DB.ExecContext(ctx,
		`UPDATE refresh_tokens SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL`, tokenHash)
	return err
}
