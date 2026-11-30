package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
)

type TenancyRequest struct {
	ID                int64   `json:"id"`
	TenancyID         int64   `json:"tenancy_id"`
	Type              string  `json:"type"`
	RequestedMonths   *int    `json:"requested_months"`
	RequestedEndDate  *string `json:"requested_end_date"`
	ProposedPrice     *int64  `json:"proposed_price"`
	Status            string  `json:"status"`
	Note              *string `json:"note"`
	ResidentName      string  `json:"resident_name"`
	ResidentAvatarURL *string `json:"resident_avatar_url"`
	RoomNumber        string  `json:"room_number"`
	CreatedAt         string  `json:"created_at"`
}

type RequestInput struct {
	Type    string `json:"type" binding:"required,oneof=renew checkout"`
	Months  int    `json:"months"`
	EndDate string `json:"end_date"`
}

type DecideRequestInput struct {
	Approve       bool   `json:"approve"`
	ProposedPrice *int64 `json:"proposed_price"`
	Note          string `json:"note" binding:"max=255"`
	Override      bool   `json:"override"`
}

func (s *Store) CreateRequest(ctx context.Context, kosID, userID int64, in RequestInput) (int64, error) {
	var id int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var tenancyID int64
		var lease string
		err := tx.QueryRowContext(ctx,
			`SELECT id, lease_type FROM tenancies WHERE kos_id = ? AND user_id = ? AND status = 'active' FOR UPDATE`,
			kosID, userID).Scan(&tenancyID, &lease)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("kamu tidak punya sewa aktif di kos ini")
		}
		if err != nil {
			return err
		}
		var months, endDate any
		switch in.Type {
		case "renew":
			if lease != "fixed" {
				return Invalid("sewa bulanan lanjut otomatis, tidak perlu perpanjang")
			}
			if in.Months < 1 || in.Months > 24 {
				return Invalid("durasi perpanjangan 1-24 bulan")
			}
			months = in.Months
		case "checkout":
			if _, err := parseDate(in.EndDate); err != nil {
				return Invalid("tanggal keluar tidak valid (YYYY-MM-DD)")
			}
			if in.EndDate < today() {
				return Invalid("tanggal keluar tidak boleh di masa lalu")
			}
			endDate = in.EndDate
		}
		var pending int
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM tenancy_requests WHERE tenancy_id = ? AND kos_id = ? AND status = 'pending'`,
			tenancyID, kosID).Scan(&pending); err != nil {
			return err
		}
		if pending > 0 {
			return Conflict("masih ada pengajuan yang menunggu keputusan")
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO tenancy_requests (kos_id, tenancy_id, type, requested_months, requested_end_date, requested_by)
			 VALUES (?, ?, ?, ?, ?, ?)`, kosID, tenancyID, in.Type, months, endDate, userID)
		if err != nil {
			return err
		}
		id, err = res.LastInsertId()
		return err
	})
	return id, err
}

func (s *Store) ListRequests(ctx context.Context, kosID int64, status string, userID int64) ([]TenancyRequest, error) {
	q := `SELECT q.id, q.tenancy_id, q.type, q.requested_months, q.requested_end_date, q.proposed_price,
	             q.status, q.note, u.name, u.avatar_file, r.number, q.created_at
	      FROM tenancy_requests q
	      JOIN tenancies t ON t.id = q.tenancy_id AND t.kos_id = q.kos_id
	      JOIN users u ON u.id = t.user_id
	      JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id
	      WHERE q.kos_id = ?`
	args := []any{kosID}
	if status != "" {
		q += ` AND q.status = ?`
		args = append(args, status)
	}
	if userID != 0 {
		q += ` AND t.user_id = ?`
		args = append(args, userID)
	}
	q += ` ORDER BY q.id DESC LIMIT 200`
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []TenancyRequest{}
	for rows.Next() {
		var r TenancyRequest
		var avatarFile sql.NullString
		if err := rows.Scan(&r.ID, &r.TenancyID, &r.Type, &r.RequestedMonths, &r.RequestedEndDate, &r.ProposedPrice,
			&r.Status, &r.Note, &r.ResidentName, &avatarFile, &r.RoomNumber, &r.CreatedAt); err != nil {
			return nil, err
		}
		r.ResidentAvatarURL = avatarURL(avatarFile)
		out = append(out, r)
	}
	return out, rows.Err()
}

// DecideRequest: setujui/tolak pengajuan.
//   - renew: end_date bergeser + harga baru (opsional). Diblokir kalau ada tagihan telat tanpa
//     dispensasi, kecuali Override.
//   - checkout: end_date diset ke tanggal keluar. Sewa baru berakhir saat pengelola menekan "Selesaikan sewa".
func (s *Store) DecideRequest(ctx context.Context, kosID, reqID, userID int64, in DecideRequestInput) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var tenancyID int64
		var typ, status string
		var months *int
		var endDate *string
		err := tx.QueryRowContext(ctx,
			`SELECT tenancy_id, type, requested_months, requested_end_date, status
			 FROM tenancy_requests WHERE id = ? AND kos_id = ? FOR UPDATE`, reqID, kosID).
			Scan(&tenancyID, &typ, &months, &endDate, &status)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("pengajuan tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "pending" {
			return Conflict("pengajuan sudah diputuskan")
		}
		note := nullStr(strings.TrimSpace(in.Note))

		if !in.Approve {
			_, err = tx.ExecContext(ctx,
				`UPDATE tenancy_requests SET status = 'rejected', note = ?, decided_by = ?, decided_at = NOW() WHERE id = ?`,
				note, userID, reqID)
			return err
		}

		var tStatus string
		if err := tx.QueryRowContext(ctx,
			`SELECT status FROM tenancies WHERE id = ? AND kos_id = ? FOR UPDATE`, tenancyID, kosID).Scan(&tStatus); err != nil {
			return err
		}
		if tStatus != "active" {
			return Conflict("sewa ini sudah tidak aktif")
		}

		switch typ {
		case "renew":
			if !in.Override {
				var overdue int
				if err := tx.QueryRowContext(ctx,
					`SELECT COUNT(*) FROM invoices
					 WHERE tenancy_id = ? AND kos_id = ? AND status IN ('unpaid','pending_verification','partial')
					   AND COALESCE(promised_date, due_date) < CURDATE()`, tenancyID, kosID).Scan(&overdue); err != nil {
					return err
				}
				if overdue > 0 {
					return Conflict("masih ada tagihan telat tanpa dispensasi; selesaikan dulu atau setujui dengan override")
				}
			}
			if in.ProposedPrice != nil && *in.ProposedPrice < 1 {
				return Invalid("harga baru tidak valid")
			}
			if months == nil {
				return Invalid("pengajuan tidak punya durasi")
			}
			if _, err := tx.ExecContext(ctx,
				`UPDATE tenancies
				 SET end_date = DATE_ADD(GREATEST(end_date, CURDATE()), INTERVAL ? MONTH),
				     monthly_price = COALESCE(?, monthly_price)
				 WHERE id = ? AND kos_id = ?`, *months, in.ProposedPrice, tenancyID, kosID); err != nil {
				return err
			}
		case "checkout":
			if endDate == nil {
				return Invalid("pengajuan tidak punya tanggal keluar")
			}
			if _, err := tx.ExecContext(ctx,
				`UPDATE tenancies SET end_date = ? WHERE id = ? AND kos_id = ?`, *endDate, tenancyID, kosID); err != nil {
				return err
			}
		}
		_, err = tx.ExecContext(ctx,
			`UPDATE tenancy_requests
			 SET status = 'approved', proposed_price = ?, note = ?, decided_by = ?, decided_at = NOW() WHERE id = ?`,
			in.ProposedPrice, note, userID, reqID)
		return err
	})
}
