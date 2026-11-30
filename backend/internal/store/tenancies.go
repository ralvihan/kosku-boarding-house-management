package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
)

type Tenancy struct {
	ID                int64   `json:"id"`
	RoomID            int64   `json:"room_id"`
	RoomNumber        string  `json:"room_number"`
	UserID            int64   `json:"user_id"`
	ResidentName      string  `json:"resident_name"`
	ResidentAvatarURL *string `json:"resident_avatar_url"`
	ResidentEmail     string  `json:"resident_email"`
	ResidentPhone     *string `json:"resident_phone"`
	StartDate         string  `json:"start_date"`
	EndDate           *string `json:"end_date"`
	DaysLeft          *int    `json:"days_left"`
	LeaseType         string  `json:"lease_type"`
	DueDay            int     `json:"due_day"`
	MonthlyPrice      int64   `json:"monthly_price"`
	DepositAmount     int64   `json:"deposit_amount"`
	DepositStatus     string  `json:"deposit_status"`
	Status            string  `json:"status"`
	DirectoryHidden   bool    `json:"directory_hidden"`
}

type TenancyInput struct {
	RoomID        int64  `json:"room_id" binding:"required"`
	ResidentEmail string `json:"resident_email" binding:"required,email"`
	StartDate     string `json:"start_date" binding:"required"`
	LeaseType     string `json:"lease_type" binding:"required,oneof=monthly fixed"`
	Months        int    `json:"months"`
	DueDay        int    `json:"due_day" binding:"required,min=1,max=28"`
	MonthlyPrice  *int64 `json:"monthly_price"`
	DepositAmount int64  `json:"deposit_amount" binding:"min=0"`
}

// ListTenancies: status "" = semua. userID 0 = semua penghuni.
func (s *Store) ListTenancies(ctx context.Context, kosID int64, status string, userID int64) ([]Tenancy, error) {
	q := `SELECT t.id, t.room_id, r.number, t.user_id, u.name, u.avatar_file, u.email, u.phone,
	             t.start_date, t.end_date, DATEDIFF(t.end_date, CURDATE()),
	             t.lease_type, t.due_day, t.monthly_price, t.deposit_amount, t.deposit_status, t.status,
	             t.directory_hidden
	      FROM tenancies t
	      JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id
	      JOIN users u ON u.id = t.user_id
	      WHERE t.kos_id = ?`
	args := []any{kosID}
	if status != "" {
		q += ` AND t.status = ?`
		args = append(args, status)
	}
	if userID != 0 {
		q += ` AND t.user_id = ?`
		args = append(args, userID)
	}
	q += ` ORDER BY FIELD(t.status,'active','pending','ended'), r.number`

	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Tenancy{}
	for rows.Next() {
		var t Tenancy
		var avatarFile sql.NullString
		if err := rows.Scan(&t.ID, &t.RoomID, &t.RoomNumber, &t.UserID, &t.ResidentName, &avatarFile, &t.ResidentEmail, &t.ResidentPhone,
			&t.StartDate, &t.EndDate, &t.DaysLeft, &t.LeaseType, &t.DueDay, &t.MonthlyPrice,
			&t.DepositAmount, &t.DepositStatus, &t.Status, &t.DirectoryHidden); err != nil {
			return nil, err
		}
		t.ResidentAvatarURL = avatarURL(avatarFile)
		out = append(out, t)
	}
	return out, rows.Err()
}

type ResidentDirectoryEntry struct {
	RoomNumber string  `json:"room_number"`
	Name       string  `json:"name"`
	AvatarURL  *string `json:"avatar_url"`
}

func (s *Store) ResidentDirectory(ctx context.Context, kosID int64, fullNames bool) ([]ResidentDirectoryEntry, error) {
	query := `SELECT r.number, u.name, u.avatar_file
	          FROM tenancies t
	          JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id
	          JOIN users u ON u.id = t.user_id
	          WHERE t.kos_id = ? AND t.status = 'active'`
	if !fullNames {
		query += ` AND t.directory_hidden = 0`
	}
	query += ` ORDER BY r.number, u.name`
	rows, err := s.DB.QueryContext(ctx, query, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []ResidentDirectoryEntry{}
	for rows.Next() {
		var entry ResidentDirectoryEntry
		var avatarFile sql.NullString
		if err := rows.Scan(&entry.RoomNumber, &entry.Name, &avatarFile); err != nil {
			return nil, err
		}
		entry.AvatarURL = avatarURL(avatarFile)
		if !fullNames {
			entry.Name = maskedName(entry.Name)
		}
		out = append(out, entry)
	}
	return out, rows.Err()
}

func maskedName(name string) string {
	parts := strings.Fields(name)
	for i, part := range parts {
		runes := []rune(part)
		if len(runes) == 0 {
			continue
		}
		stars := len(runes) - 1
		if stars < 3 {
			stars = 3
		}
		parts[i] = string(runes[0]) + strings.Repeat("*", stars)
	}
	return strings.Join(parts, " ")
}

func (s *Store) SetDirectoryHidden(ctx context.Context, kosID, userID int64, hidden bool) error {
	result, err := s.DB.ExecContext(ctx,
		`UPDATE tenancies SET directory_hidden = ?
		 WHERE kos_id = ? AND user_id = ? AND status = 'active'`, hidden, kosID, userID)
	if err != nil {
		return err
	}
	changed, err := result.RowsAffected()
	if err != nil {
		return err
	}
	if changed == 0 {
		var count int64
		if err := s.DB.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM tenancies WHERE kos_id = ? AND user_id = ? AND status = 'active'`,
			kosID, userID).Scan(&count); err != nil {
			return err
		}
		if count == 0 {
			return NotFound("sewa aktif tidak ditemukan")
		}
	}
	return nil
}

// CreateTenancy memasukkan penghuni ke kamar. Penghuni harus sudah punya akun (dicari lewat email).
// Dalam satu transaksi: jadikan dia member 'resident', buat tenancy aktif, tandai kamar terisi,
// dan buat tagihan pertama.
func (s *Store) CreateTenancy(ctx context.Context, kosID int64, in TenancyInput) (int64, error) {
	start, err := parseDate(in.StartDate)
	if err != nil {
		return 0, Invalid("tanggal mulai tidak valid (YYYY-MM-DD)")
	}
	var endDate any
	if in.LeaseType == "fixed" {
		if in.Months < 1 || in.Months > 60 {
			return 0, Invalid("kontrak berjangka butuh durasi 1-60 bulan")
		}
		endDate = start.AddDate(0, in.Months, 0).Format(dateLayout)
	}

	var tenancyID int64
	err = s.inTx(ctx, func(tx *sql.Tx) error {
		var userID int64
		err := tx.QueryRowContext(ctx, `SELECT id FROM users WHERE email = ?`,
			strings.ToLower(strings.TrimSpace(in.ResidentEmail))).Scan(&userID)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("email itu belum punya akun, minta penghuni daftar dulu")
		}
		if err != nil {
			return err
		}

		var roomPrice int64
		err = tx.QueryRowContext(ctx,
			`SELECT rt.price_monthly FROM rooms r
			 JOIN room_types rt ON rt.id = r.room_type_id AND rt.kos_id = r.kos_id
			 WHERE r.id = ? AND r.kos_id = ? FOR UPDATE`, in.RoomID, kosID).Scan(&roomPrice)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("kamar tidak ditemukan")
		}
		if err != nil {
			return err
		}
		price := roomPrice
		if in.MonthlyPrice != nil {
			if *in.MonthlyPrice < 1 {
				return Invalid("harga bulanan tidak valid")
			}
			price = *in.MonthlyPrice
		}

		var role string
		err = tx.QueryRowContext(ctx, `SELECT role FROM kos_members WHERE kos_id = ? AND user_id = ?`, kosID, userID).Scan(&role)
		switch {
		case errors.Is(err, sql.ErrNoRows):
			if _, err := tx.ExecContext(ctx,
				`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'resident')`, kosID, userID); err != nil {
				return err
			}
		case err != nil:
			return err
		case role != "resident":
			return Conflict("pengguna ini sudah jadi owner/pengelola di kos ini")
		}

		depositStatus := "none"
		if in.DepositAmount > 0 {
			depositStatus = "held"
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO tenancies (kos_id, room_id, user_id, start_date, end_date, lease_type, due_day,
			                        monthly_price, deposit_amount, deposit_status, status)
			 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')`,
			kosID, in.RoomID, userID, in.StartDate, endDate, in.LeaseType, in.DueDay,
			price, in.DepositAmount, depositStatus)
		if err != nil {
			if isDup(err) {
				return Conflict("kamar sudah punya penghuni aktif")
			}
			return err
		}
		tenancyID, err = res.LastInsertId()
		if err != nil {
			return err
		}
		if _, err := tx.ExecContext(ctx, `UPDATE rooms SET status = 'occupied' WHERE id = ? AND kos_id = ?`, in.RoomID, kosID); err != nil {
			return err
		}
		// tagihan pertama: bulan mulai, jatuh tempo = hari masuk
		_, err = tx.ExecContext(ctx,
			`INSERT INTO invoices (kos_id, tenancy_id, period, amount, due_date)
			 VALUES (?, ?, DATE_FORMAT(?, '%Y-%m-01'), ?, ?)`,
			kosID, tenancyID, in.StartDate, price, in.StartDate)
		return err
	})
	return tenancyID, err
}

// EndTenancy menyelesaikan sewa. Mengembalikan jumlah tagihan yang masih terbuka (utang).
func (s *Store) EndTenancy(ctx context.Context, kosID, tenancyID int64, depositStatus string) (int, bool, error) {
	outstanding := 0
	accessRevoked := false
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var status string
		var roomID, userID, deposit int64
		err := tx.QueryRowContext(ctx,
			`SELECT status, room_id, user_id, deposit_amount FROM tenancies WHERE id = ? AND kos_id = ? FOR UPDATE`,
			tenancyID, kosID).Scan(&status, &roomID, &userID, &deposit)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("sewa tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "active" {
			return Conflict("sewa ini sudah tidak aktif")
		}
		final := "none"
		if deposit > 0 {
			if depositStatus != "refunded" && depositStatus != "forfeited" {
				return Invalid("tentukan nasib deposit: refunded (dikembalikan) atau forfeited (hangus)")
			}
			final = depositStatus
		}
		if _, err := tx.ExecContext(ctx,
			`UPDATE tenancies
			 SET status = 'ended', deposit_status = ?,
			     end_date = IF(end_date IS NULL OR end_date > CURDATE(), CURDATE(), end_date)
			 WHERE id = ? AND kos_id = ?`, final, tenancyID, kosID); err != nil {
			return err
		}
		if _, err := tx.ExecContext(ctx,
			`UPDATE rooms SET status = 'available' WHERE id = ? AND kos_id = ? AND status = 'occupied'`, roomID, kosID); err != nil {
			return err
		}
		// batalkan tagihan bulan depan yang belum disentuh sama sekali
		if _, err := tx.ExecContext(ctx,
			`UPDATE invoices SET status = 'cancelled'
			 WHERE tenancy_id = ? AND kos_id = ? AND status = 'unpaid'
			   AND period > DATE_FORMAT(CURDATE(), '%Y-%m-01')`, tenancyID, kosID); err != nil {
			return err
		}
		var activeTenancies int
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM tenancies WHERE kos_id = ? AND user_id = ? AND status = 'active'`,
			kosID, userID).Scan(&activeTenancies); err != nil {
			return err
		}
		if activeTenancies == 0 {
			result, err := tx.ExecContext(ctx,
				`DELETE FROM kos_members WHERE kos_id = ? AND user_id = ? AND role = 'resident'`,
				kosID, userID)
			if err != nil {
				return err
			}
			removed, err := result.RowsAffected()
			if err != nil {
				return err
			}
			accessRevoked = removed > 0
		}
		return tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM invoices
			 WHERE tenancy_id = ? AND kos_id = ? AND status IN ('unpaid','pending_verification','partial')`,
			tenancyID, kosID).Scan(&outstanding)
	})
	return outstanding, accessRevoked, err
}

func (s *Store) RevokeResidentAccess(ctx context.Context, kosID, tenancyID int64) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var userID int64
		var status string
		err := tx.QueryRowContext(ctx,
			`SELECT user_id, status FROM tenancies WHERE id = ? AND kos_id = ? FOR UPDATE`,
			tenancyID, kosID).Scan(&userID, &status)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("riwayat sewa tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "ended" {
			return Conflict("akses hanya bisa dicabut setelah sewa berakhir")
		}

		var activeTenancies int
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM tenancies WHERE kos_id = ? AND user_id = ? AND status = 'active'`,
			kosID, userID).Scan(&activeTenancies); err != nil {
			return err
		}
		if activeTenancies > 0 {
			return Conflict("penghuni masih memiliki sewa aktif di kos ini")
		}

		result, err := tx.ExecContext(ctx,
			`DELETE FROM kos_members WHERE kos_id = ? AND user_id = ? AND role = 'resident'`,
			kosID, userID)
		if err != nil {
			return err
		}
		removed, err := result.RowsAffected()
		if err != nil {
			return err
		}
		if removed == 0 {
			return NotFound("akses penghuni sudah dicabut")
		}
		return nil
	})
}
