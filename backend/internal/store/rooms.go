package store

import (
	"context"
	"database/sql"
	"errors"
)

type RoomType struct {
	ID           int64    `json:"id"`
	Name         string   `json:"name"`
	PriceMonthly int64    `json:"price_monthly"`
	SizeM2       *float64 `json:"size_m2"`
	Description  *string  `json:"description"`
	RoomCount    int      `json:"room_count"`
}

type RoomTypeInput struct {
	Name         string   `json:"name" binding:"required,max=100"`
	PriceMonthly int64    `json:"price_monthly" binding:"required,min=1"`
	SizeM2       *float64 `json:"size_m2"`
	Description  string   `json:"description"`
}

type Room struct {
	ID                int64   `json:"id"`
	RoomTypeID        int64   `json:"room_type_id"`
	TypeName          string  `json:"type_name"`
	Number            string  `json:"number"`
	Floor             *int    `json:"floor"`
	Status            string  `json:"status"`
	ResidentName      *string `json:"resident_name"`
	ResidentAvatarURL *string `json:"resident_avatar_url"`
	TenancyID         *int64  `json:"tenancy_id"`
}

type RoomInput struct {
	RoomTypeID int64  `json:"room_type_id" binding:"required"`
	Number     string `json:"number" binding:"required,max=20"`
	Floor      *int   `json:"floor"`
}

func (s *Store) ListRoomTypes(ctx context.Context, kosID int64) ([]RoomType, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT rt.id, rt.name, rt.price_monthly, rt.size_m2, rt.description,
		        (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id AND r.kos_id = rt.kos_id)
		 FROM room_types rt WHERE rt.kos_id = ? ORDER BY rt.price_monthly, rt.name`, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []RoomType{}
	for rows.Next() {
		var t RoomType
		if err := rows.Scan(&t.ID, &t.Name, &t.PriceMonthly, &t.SizeM2, &t.Description, &t.RoomCount); err != nil {
			return nil, err
		}
		out = append(out, t)
	}
	return out, rows.Err()
}

func (s *Store) CreateRoomType(ctx context.Context, kosID int64, in RoomTypeInput) (int64, error) {
	res, err := s.DB.ExecContext(ctx,
		`INSERT INTO room_types (kos_id, name, price_monthly, size_m2, description) VALUES (?, ?, ?, ?, ?)`,
		kosID, in.Name, in.PriceMonthly, in.SizeM2, nullStr(in.Description))
	if err != nil {
		return 0, err
	}
	return res.LastInsertId()
}

func (s *Store) UpdateRoomType(ctx context.Context, kosID, typeID int64, in RoomTypeInput) error {
	res, err := s.DB.ExecContext(ctx,
		`UPDATE room_types SET name = ?, price_monthly = ?, size_m2 = ? WHERE id = ? AND kos_id = ?`,
		in.Name, in.PriceMonthly, in.SizeM2, typeID, kosID)
	if err != nil {
		return err
	}
	changed, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var exists int
		if err := s.DB.QueryRowContext(ctx, `SELECT COUNT(*) FROM room_types WHERE id = ? AND kos_id = ?`, typeID, kosID).Scan(&exists); err != nil {
			return err
		}
		if exists == 0 {
			return NotFound("tipe kamar tidak ditemukan")
		}
	}
	return nil
}

func (s *Store) DeleteRoomType(ctx context.Context, kosID, typeID int64) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var exists int
		err := tx.QueryRowContext(ctx, `SELECT 1 FROM room_types WHERE id = ? AND kos_id = ? FOR UPDATE`, typeID, kosID).Scan(&exists)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("tipe kamar tidak ditemukan")
		}
		if err != nil {
			return err
		}
		var roomCount int
		if err := tx.QueryRowContext(ctx, `SELECT COUNT(*) FROM rooms WHERE room_type_id = ? AND kos_id = ?`, typeID, kosID).Scan(&roomCount); err != nil {
			return err
		}
		if roomCount > 0 {
			return Conflict("tipe kamar masih digunakan oleh kamar")
		}
		_, err = tx.ExecContext(ctx, `DELETE FROM room_types WHERE id = ? AND kos_id = ?`, typeID, kosID)
		if isFK(err) {
			return Conflict("tipe kamar masih digunakan oleh kamar")
		}
		return err
	})
}

func (s *Store) ListRooms(ctx context.Context, kosID int64) ([]Room, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT r.id, r.room_type_id, rt.name, r.number, r.floor,
		        CASE WHEN t.id IS NOT NULL THEN 'occupied' ELSE r.status END,
		        u.name, u.avatar_file, t.id
		 FROM rooms r
		 JOIN room_types rt ON rt.id = r.room_type_id AND rt.kos_id = r.kos_id
		 LEFT JOIN tenancies t ON t.room_id = r.id AND t.kos_id = r.kos_id AND t.status = 'active'
		 LEFT JOIN users u ON u.id = t.user_id
		 WHERE r.kos_id = ? ORDER BY r.number`, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Room{}
	for rows.Next() {
		var r Room
		var avatarFile sql.NullString
		if err := rows.Scan(&r.ID, &r.RoomTypeID, &r.TypeName, &r.Number, &r.Floor, &r.Status, &r.ResidentName, &avatarFile, &r.TenancyID); err != nil {
			return nil, err
		}
		r.ResidentAvatarURL = avatarURL(avatarFile)
		out = append(out, r)
	}
	return out, rows.Err()
}

func (s *Store) CreateRoom(ctx context.Context, kosID int64, in RoomInput) (int64, error) {
	res, err := s.DB.ExecContext(ctx,
		`INSERT INTO rooms (kos_id, room_type_id, number, floor) VALUES (?, ?, ?, ?)`,
		kosID, in.RoomTypeID, in.Number, in.Floor)
	if err != nil {
		if isDup(err) {
			return 0, Conflict("nomor kamar sudah ada")
		}
		if isFK(err) {
			return 0, Invalid("tipe kamar tidak valid")
		}
		return 0, err
	}
	return res.LastInsertId()
}

// SetRoomStatus: hanya available/maintenance. Status "occupied" diturunkan dari tenancy aktif.
func (s *Store) SetRoomStatus(ctx context.Context, kosID, roomID int64, status string) error {
	if status != "available" && status != "maintenance" {
		return Invalid("status harus available atau maintenance")
	}
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var one int
		err := tx.QueryRowContext(ctx, `SELECT 1 FROM rooms WHERE id = ? AND kos_id = ? FOR UPDATE`, roomID, kosID).Scan(&one)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("kamar tidak ditemukan")
		}
		if err != nil {
			return err
		}
		var active int
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM tenancies WHERE room_id = ? AND kos_id = ? AND status = 'active'`, roomID, kosID).Scan(&active); err != nil {
			return err
		}
		if active > 0 {
			return Conflict("kamar sedang terisi")
		}
		_, err = tx.ExecContext(ctx, `UPDATE rooms SET status = ? WHERE id = ? AND kos_id = ?`, status, roomID, kosID)
		return err
	})
}
