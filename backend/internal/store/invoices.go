package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

type Invoice struct {
	ID                int64   `json:"id"`
	TenancyID         int64   `json:"tenancy_id"`
	TenancyStatus     string  `json:"tenancy_status"`
	Period            string  `json:"period"`
	Amount            int64   `json:"amount"`
	Reduced           int64   `json:"reduced"`
	Paid              int64   `json:"paid"`
	Remaining         int64   `json:"remaining"`
	DueDate           string  `json:"due_date"`
	PromisedDate      *string `json:"promised_date"`
	EffectiveDue      string  `json:"effective_due"`
	Status            string  `json:"status"`
	Overdue           bool    `json:"overdue"`
	HasPendingPayment bool    `json:"has_pending_payment"`
	ResidentName      string  `json:"resident_name"`
	ResidentAvatarURL *string `json:"resident_avatar_url"`
	RoomNumber        string  `json:"room_number"`
}

type InvoiceFilter struct {
	Status        string // "" semua; boleh juga "overdue"
	TenancyStatus string // kosong/active = sewa aktif; ended = arsip penghuni keluar
	UserID        int64  // 0 = semua penghuni
	InvoiceID     int64
}

const sumReduced = `COALESCE((SELECT SUM(a.amount) FROM invoice_adjustments a
	WHERE a.invoice_id = i.id AND a.status = 'approved' AND a.type IN ('reduce','waive')), 0)`
const sumPaid = `COALESCE((SELECT SUM(p.amount) FROM payments p
	WHERE p.invoice_id = i.id AND p.status = 'confirmed'), 0)`
const invoiceNeedsAttention = `i.status IN ('unpaid','pending_verification','partial')
	AND (i.amount - ` + sumReduced + ` - ` + sumPaid + `) > 0
	AND (i.status = 'partial' OR COALESCE(i.promised_date, i.due_date) < CURDATE())
	AND EXISTS (SELECT 1 FROM tenancies t
	            WHERE t.id = i.tenancy_id AND t.kos_id = i.kos_id AND t.status = 'active')
	AND NOT EXISTS (SELECT 1 FROM payments pp
	                WHERE pp.invoice_id = i.id AND pp.kos_id = i.kos_id AND pp.status = 'pending')`

const invoiceSelect = `SELECT i.id, i.tenancy_id, t.status, DATE_FORMAT(i.period, '%Y-%m'), i.amount, ` + sumReduced + `, ` + sumPaid + `,
	i.due_date, i.promised_date, COALESCE(i.promised_date, i.due_date), i.status,
	(COALESCE(i.promised_date, i.due_date) < CURDATE()),
	EXISTS(SELECT 1 FROM payments pp WHERE pp.invoice_id = i.id AND pp.kos_id = i.kos_id AND pp.status = 'pending'),
	u.name, u.avatar_file, r.number
	FROM invoices i
	JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
	JOIN users u ON u.id = t.user_id
	JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id`

func (s *Store) ListInvoices(ctx context.Context, kosID int64, f InvoiceFilter) ([]Invoice, error) {
	q := invoiceSelect + ` WHERE i.kos_id = ?`
	args := []any{kosID}
	tenancyStatus := f.TenancyStatus
	if tenancyStatus == "" {
		tenancyStatus = "active"
	}
	if tenancyStatus != "active" && tenancyStatus != "ended" {
		return nil, Invalid("filter status sewa tidak valid")
	}
	q += ` AND t.status = ?`
	args = append(args, tenancyStatus)
	if f.Status != "" && f.Status != "overdue" {
		q += ` AND i.status = ?`
		args = append(args, f.Status)
	}
	if f.UserID != 0 {
		q += ` AND t.user_id = ?`
		args = append(args, f.UserID)
	}
	if f.InvoiceID != 0 {
		q += ` AND i.id = ?`
		args = append(args, f.InvoiceID)
	}
	q += ` ORDER BY i.period DESC, r.number LIMIT 500`

	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Invoice{}
	for rows.Next() {
		var v Invoice
		var late bool
		var avatarFile sql.NullString
		if err := rows.Scan(&v.ID, &v.TenancyID, &v.TenancyStatus, &v.Period, &v.Amount, &v.Reduced, &v.Paid,
			&v.DueDate, &v.PromisedDate, &v.EffectiveDue, &v.Status, &late, &v.HasPendingPayment,
			&v.ResidentName, &avatarFile, &v.RoomNumber); err != nil {
			return nil, err
		}
		v.ResidentAvatarURL = avatarURL(avatarFile)
		v.Remaining = v.Amount - v.Reduced - v.Paid
		v.Overdue = late && v.Remaining > 0 &&
			(v.Status == "unpaid" || v.Status == "pending_verification" || v.Status == "partial")
		if f.Status == "overdue" && !v.Overdue {
			continue
		}
		out = append(out, v)
	}
	return out, rows.Err()
}

// GenerateInvoices membuat tagihan untuk periode "YYYY-MM". kosID 0 = semua kos.
// Aman dipanggil berulang: tagihan yang sudah ada dilewati (UNIQUE tenancy_id+period).
// Mengembalikan jumlah tagihan baru.
func (s *Store) GenerateInvoices(ctx context.Context, kosID int64, period string) (int64, error) {
	first := period + "-01"
	if _, err := parseDate(first); err != nil {
		return 0, Invalid("periode tidak valid (YYYY-MM)")
	}
	q := `INSERT INTO invoices (kos_id, tenancy_id, period, amount, due_date)
	      SELECT t.kos_id, t.id, ?, t.monthly_price, DATE_ADD(?, INTERVAL t.due_day - 1 DAY)
	      FROM tenancies t
	      WHERE t.status = 'active' AND t.start_date <= LAST_DAY(?) AND (t.end_date IS NULL OR t.end_date >= ?)`
	args := []any{first, first, first, first}
	if kosID != 0 {
		q += ` AND t.kos_id = ?`
		args = append(args, kosID)
	}
	q += ` ON DUPLICATE KEY UPDATE period = period`
	res, err := s.DB.ExecContext(ctx, q, args...)
	if err != nil {
		return 0, err
	}
	return res.RowsAffected()
}

// ---------- keadaan tagihan & hitung ulang status ----------

type invoiceState struct {
	Amount   int64
	Paid     int64
	Reduced  int64
	Status   string
	DueDate  string
	Promised *string
}

func (st invoiceState) remaining() int64 { return st.Amount - st.Reduced - st.Paid }

func (st invoiceState) effectiveDue() string {
	if st.Promised != nil {
		return *st.Promised
	}
	return st.DueDate
}

func (st invoiceState) open() bool {
	return st.Status == "unpaid" || st.Status == "pending_verification" || st.Status == "partial"
}

// loadInvoice mengunci baris tagihan (FOR UPDATE) dan menghitung total bayar/keringanan.
func loadInvoice(ctx context.Context, tx *sql.Tx, kosID, invoiceID int64) (invoiceState, error) {
	var st invoiceState
	err := tx.QueryRowContext(ctx,
		`SELECT i.amount, i.status, i.due_date, i.promised_date, `+sumReduced+`, `+sumPaid+`
		 FROM invoices i WHERE i.id = ? AND i.kos_id = ? FOR UPDATE`, invoiceID, kosID).
		Scan(&st.Amount, &st.Status, &st.DueDate, &st.Promised, &st.Reduced, &st.Paid)
	if errors.Is(err, sql.ErrNoRows) {
		return st, NotFound("tagihan tidak ditemukan")
	}
	return st, err
}

// recalcInvoice menurunkan status tagihan dari pembayaran dan keringanan yang ada.
func recalcInvoice(ctx context.Context, tx *sql.Tx, kosID, invoiceID int64) error {
	st, err := loadInvoice(ctx, tx, kosID, invoiceID)
	if err != nil {
		return err
	}
	if st.Status == "cancelled" {
		return nil
	}
	var pending int
	if err := tx.QueryRowContext(ctx,
		`SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND status = 'pending'`, invoiceID).Scan(&pending); err != nil {
		return err
	}
	next := "unpaid"
	switch rem := st.remaining(); {
	case rem <= 0 && st.Paid == 0:
		next = "waived"
	case rem <= 0:
		next = "paid"
	case st.Paid > 0:
		next = "partial"
	case pending > 0:
		next = "pending_verification"
	}
	_, err = tx.ExecContext(ctx,
		`UPDATE invoices
		 SET status = ?, paid_at = CASE WHEN ? = 'paid' THEN COALESCE(paid_at, NOW()) ELSE NULL END
		 WHERE id = ? AND kos_id = ?`, next, next, invoiceID, kosID)
	return err
}

// ---------- keringanan (dispensasi) ----------

type AdjustInput struct {
	Type         string `json:"type" binding:"required,oneof=extend reduce waive"`
	Amount       int64  `json:"amount" binding:"min=0"`
	PromisedDate string `json:"promised_date"`
	Reason       string `json:"reason" binding:"required,max=255"`
}

type Adjustment struct {
	ID                   int64   `json:"id"`
	InvoiceID            int64   `json:"invoice_id"`
	Period               string  `json:"period"`
	Type                 string  `json:"type"`
	Amount               int64   `json:"amount"`
	PromisedDate         *string `json:"promised_date"`
	Reason               string  `json:"reason"`
	Status               string  `json:"status"`
	ResidentName         string  `json:"resident_name"`
	ResidentAvatarURL    *string `json:"resident_avatar_url"`
	RoomNumber           string  `json:"room_number"`
	RequestedBy          string  `json:"requested_by"`
	RequestedByAvatarURL *string `json:"requested_by_avatar_url"`
	CreatedAt            string  `json:"created_at"`
}

// validateAdjust memeriksa keringanan terhadap keadaan tagihan saat ini
// dan mengembalikan nominal yang akan dicatat.
func validateAdjust(st invoiceState, typ string, amount int64, promised string) (int64, error) {
	if !st.open() {
		return 0, Conflict("tagihan sudah selesai atau dibatalkan")
	}
	rem := st.remaining()
	switch typ {
	case "extend":
		if _, err := parseDate(promised); err != nil {
			return 0, Invalid("tanggal janji tidak valid (YYYY-MM-DD)")
		}
		if promised <= st.effectiveDue() {
			return 0, Invalid("tanggal janji harus setelah jatuh tempo saat ini")
		}
		return 0, nil
	case "reduce":
		if amount <= 0 || amount > rem {
			return 0, Invalid("nominal pengurangan harus antara 1 dan sisa tagihan")
		}
		return amount, nil
	case "waive":
		if rem <= 0 {
			return 0, Conflict("tagihan sudah lunas")
		}
		return rem, nil
	}
	return 0, Invalid("jenis keringanan tidak dikenal")
}

func applyAdjustment(ctx context.Context, tx *sql.Tx, kosID, invoiceID int64, typ, promised string) error {
	if typ == "extend" {
		if _, err := tx.ExecContext(ctx,
			`UPDATE invoices SET promised_date = ? WHERE id = ? AND kos_id = ?`, promised, invoiceID, kosID); err != nil {
			return err
		}
	}
	return recalcInvoice(ctx, tx, kosID, invoiceID)
}

// AdjustInvoice mencatat keringanan. Aturan:
//   - owner: semua jenis langsung disetujui
//   - manager: hanya "extend" maksimal 14 hari dari jatuh tempo asli yang langsung disetujui,
//     selebihnya jadi pengajuan (pending) untuk disetujui owner
//
// Mengembalikan "approved" atau "pending".
func (s *Store) AdjustInvoice(ctx context.Context, kosID, invoiceID, userID int64, role string, in AdjustInput) (string, error) {
	if strings.TrimSpace(in.Reason) == "" {
		return "", Invalid("alasan wajib diisi")
	}
	status := "pending"
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		st, err := loadInvoice(ctx, tx, kosID, invoiceID)
		if err != nil {
			return err
		}
		amount, err := validateAdjust(st, in.Type, in.Amount, in.PromisedDate)
		if err != nil {
			return err
		}
		auto := role == "owner"
		if role == "manager" && in.Type == "extend" {
			due, err := parseDate(st.DueDate)
			if err != nil {
				return err
			}
			auto = in.PromisedDate <= due.AddDate(0, 0, 14).Format(dateLayout)
		}
		var approvedBy, promised any
		if auto {
			status = "approved"
			approvedBy = userID
		}
		if in.Type == "extend" {
			promised = in.PromisedDate
		}
		if _, err := tx.ExecContext(ctx,
			`INSERT INTO invoice_adjustments
			   (kos_id, invoice_id, type, amount, promised_date, reason, status, requested_by, approved_by, approved_at)
			 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? = 'approved', NOW(), NULL))`,
			kosID, invoiceID, in.Type, amount, promised, strings.TrimSpace(in.Reason), status, userID, approvedBy, status); err != nil {
			return err
		}
		if auto {
			return applyAdjustment(ctx, tx, kosID, invoiceID, in.Type, in.PromisedDate)
		}
		return nil
	})
	return status, err
}

func (s *Store) DecideAdjustment(ctx context.Context, kosID, adjID, userID int64, approve bool) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var invoiceID, amount int64
		var typ, status string
		var promised *string
		err := tx.QueryRowContext(ctx,
			`SELECT invoice_id, type, amount, promised_date, status
			 FROM invoice_adjustments WHERE id = ? AND kos_id = ? FOR UPDATE`, adjID, kosID).
			Scan(&invoiceID, &typ, &amount, &promised, &status)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("pengajuan tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "pending" {
			return Conflict("pengajuan sudah diputuskan")
		}
		if !approve {
			_, err = tx.ExecContext(ctx,
				`UPDATE invoice_adjustments SET status = 'rejected', approved_by = ?, approved_at = NOW() WHERE id = ?`, userID, adjID)
			return err
		}
		st, err := loadInvoice(ctx, tx, kosID, invoiceID)
		if err != nil {
			return err
		}
		pd := ""
		if promised != nil {
			pd = *promised
		}
		amount, err = validateAdjust(st, typ, amount, pd) // validasi ulang: kondisi tagihan bisa sudah berubah
		if err != nil {
			return err
		}
		if _, err := tx.ExecContext(ctx,
			`UPDATE invoice_adjustments SET status = 'approved', amount = ?, approved_by = ?, approved_at = NOW() WHERE id = ?`,
			amount, userID, adjID); err != nil {
			return err
		}
		return applyAdjustment(ctx, tx, kosID, invoiceID, typ, pd)
	})
}

func (s *Store) ListAdjustments(ctx context.Context, kosID int64, status string) ([]Adjustment, error) {
	q := `SELECT a.id, a.invoice_id, DATE_FORMAT(i.period, '%Y-%m'), a.type, a.amount, a.promised_date,
	             a.reason, a.status, u.name, u.avatar_file, r.number, rb.name, rb.avatar_file, a.created_at
	      FROM invoice_adjustments a
	      JOIN invoices i ON i.id = a.invoice_id AND i.kos_id = a.kos_id
	      JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
	      JOIN users u ON u.id = t.user_id
	      JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id
	      JOIN users rb ON rb.id = a.requested_by
	      WHERE a.kos_id = ?`
	args := []any{kosID}
	if status != "" {
		q += ` AND a.status = ?`
		args = append(args, status)
	}
	q += ` ORDER BY a.id DESC LIMIT 200`
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Adjustment{}
	for rows.Next() {
		var a Adjustment
		var residentAvatarFile, requesterAvatarFile sql.NullString
		if err := rows.Scan(&a.ID, &a.InvoiceID, &a.Period, &a.Type, &a.Amount, &a.PromisedDate,
			&a.Reason, &a.Status, &a.ResidentName, &residentAvatarFile, &a.RoomNumber, &a.RequestedBy, &requesterAvatarFile, &a.CreatedAt); err != nil {
			return nil, err
		}
		a.ResidentAvatarURL = avatarURL(residentAvatarFile)
		a.RequestedByAvatarURL = avatarURL(requesterAvatarFile)
		out = append(out, a)
	}
	return out, rows.Err()
}

// monthOf dipakai job penjadwal.
func MonthOf(t time.Time) string { return t.Format("2006-01") }
