package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"strings"
	"unicode/utf8"
)

const (
	MaxKosPhotos   = 8
	PhotoURLPrefix = "/api/public/kos-photos/"
)

type KosPhoto struct {
	ID  int64  `json:"id"`
	URL string `json:"url"`
}

func (s *Store) ListPhotos(ctx context.Context, kosID int64) ([]KosPhoto, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT id, CASE WHEN COALESCE(file_name, '') <> '' THEN CONCAT(?, file_name) ELSE COALESCE(url, '') END
		 FROM kos_photos WHERE kos_id = ? ORDER BY sort_order, id`, PhotoURLPrefix, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []KosPhoto{}
	for rows.Next() {
		var p KosPhoto
		var file string
		if err := rows.Scan(&p.ID, &file); err != nil {
			return nil, err
		}
		p.URL = file
		out = append(out, p)
	}
	return out, rows.Err()
}

// AddPhoto membatasi jumlah foto per kos (dikunci lewat baris kos supaya upload paralel tidak lolos batas).
func (s *Store) AddPhoto(ctx context.Context, kosID int64, file string) (KosPhoto, error) {
	var p KosPhoto
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var lock int64
		if err := tx.QueryRowContext(ctx, `SELECT id FROM kos WHERE id = ? FOR UPDATE`, kosID).Scan(&lock); err != nil {
			if errors.Is(err, sql.ErrNoRows) {
				return NotFound("kos tidak ditemukan")
			}
			return err
		}
		var count, maxOrder int64
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*), COALESCE(MAX(sort_order), 0) FROM kos_photos WHERE kos_id = ?`, kosID).Scan(&count, &maxOrder); err != nil {
			return err
		}
		if count >= MaxKosPhotos {
			return Conflict("maksimal 8 foto per kos")
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO kos_photos (kos_id, file_name, url, sort_order) VALUES (?, ?, '', ?)`, kosID, file, maxOrder+1)
		if err != nil {
			return err
		}
		p.ID, err = res.LastInsertId()
		p.URL = PhotoURLPrefix + file
		return err
	})
	return p, err
}

// DeletePhoto mengembalikan nama file supaya handler bisa menghapusnya dari disk.
func (s *Store) DeletePhoto(ctx context.Context, kosID, photoID int64) (string, error) {
	var file string
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		err := tx.QueryRowContext(ctx,
			`SELECT COALESCE(file_name, '') FROM kos_photos WHERE id = ? AND kos_id = ? FOR UPDATE`, photoID, kosID).Scan(&file)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("foto tidak ditemukan")
		}
		if err != nil {
			return err
		}
		_, err = tx.ExecContext(ctx, `DELETE FROM kos_photos WHERE id = ?`, photoID)
		return err
	})
	return file, err
}

// CanManagePhotos: pemilik/pengelola kos itu, atau pemohon yang pengajuan kosnya masih menunggu persetujuan
// (supaya foto bisa diunggah sekalian saat mendaftarkan kos).
func (s *Store) CanManagePhotos(ctx context.Context, kosID, userID int64) (bool, error) {
	role, err := s.MemberRole(ctx, kosID, userID)
	if err != nil {
		return false, err
	}
	if role == "owner" || role == "manager" {
		return true, nil
	}
	n, err := s.scalar(ctx,
		`SELECT COUNT(*) FROM kos_registration_requests WHERE kos_id = ? AND applicant_id = ? AND status = 'pending'`,
		kosID, userID)
	return n > 0, err
}

// PhotosFor mengambil foto banyak kos sekaligus (untuk kartu di landing page).
func (s *Store) PhotosFor(ctx context.Context, kosIDs []int64) (map[int64][]string, error) {
	out := map[int64][]string{}
	if len(kosIDs) == 0 {
		return out, nil
	}
	ph := strings.TrimSuffix(strings.Repeat("?,", len(kosIDs)), ",")
	args := make([]any, len(kosIDs))
	for i, id := range kosIDs {
		args[i] = id
	}
	rows, err := s.DB.QueryContext(ctx,
		`SELECT kos_id, CASE WHEN COALESCE(file_name, '') <> '' THEN CONCAT(?, file_name) ELSE COALESCE(url, '') END
		 FROM kos_photos WHERE kos_id IN (`+ph+`) ORDER BY kos_id, sort_order, id`, append([]any{PhotoURLPrefix}, args...)...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	for rows.Next() {
		var id int64
		var file string
		if err := rows.Scan(&id, &file); err != nil {
			return nil, err
		}
		if file != "" {
			out[id] = append(out[id], file)
		}
	}
	return out, rows.Err()
}

// ---------- fasilitas ----------

func decodeFacilities(ns sql.NullString) []string {
	out := []string{}
	if ns.Valid && strings.TrimSpace(ns.String) != "" {
		_ = json.Unmarshal([]byte(ns.String), &out)
	}
	if out == nil {
		out = []string{}
	}
	return out
}

// facilitiesArg: nil = jangan ubah (NULL), slice (boleh kosong) = simpan sebagai JSON.
func facilitiesArg(in []string) (any, error) {
	if in == nil {
		return nil, nil
	}
	seen := map[string]bool{}
	out := make([]string, 0, len(in))
	for _, f := range in {
		f = strings.TrimSpace(f)
		key := strings.ToLower(f)
		if f == "" || seen[key] {
			continue
		}
		if utf8.RuneCountInString(f) > 50 {
			return nil, Invalid("nama fasilitas maksimal 50 karakter")
		}
		seen[key] = true
		out = append(out, f)
	}
	if len(out) > 30 {
		return nil, Invalid("maksimal 30 fasilitas")
	}
	b, err := json.Marshal(out)
	if err != nil {
		return nil, err
	}
	return string(b), nil
}
