package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
)

type Payment struct {
	ID                int64   `json:"id"`
	InvoiceID         int64   `json:"invoice_id"`
	Period            string  `json:"period"`
	Amount            int64   `json:"amount"`
	Method            string  `json:"method"`
	HasProof          bool    `json:"has_proof"`
	Status            string  `json:"status"`
	Note              *string `json:"note"`
	ResidentName      string  `json:"resident_name"`
	ResidentAvatarURL *string `json:"resident_avatar_url"`
	RoomNumber        string  `json:"room_number"`
	CreatedAt         string  `json:"created_at"`
}

func (s *Store) ListPayments(ctx context.Context, kosID int64, status string) ([]Payment, error) {
	q := `SELECT p.id, p.invoice_id, DATE_FORMAT(i.period, '%Y-%m'), p.amount, p.method,
	             (p.proof_url IS NOT NULL), p.status, p.note, u.name, u.avatar_file, r.number, p.created_at
	      FROM payments p
	      JOIN invoices i ON i.id = p.invoice_id AND i.kos_id = p.kos_id
	      JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
	      JOIN users u ON u.id = t.user_id
	      JOIN rooms r ON r.id = t.room_id AND r.kos_id = t.kos_id
	      WHERE p.kos_id = ?`
	args := []any{kosID}
	if status != "" {
		q += ` AND p.status = ?`
		args = append(args, status)
	}
	q += ` ORDER BY CASE p.status WHEN 'pending' THEN 0 ELSE 1 END, p.id DESC LIMIT 200`
	rows, err := s.DB.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Payment{}
	for rows.Next() {
		var p Payment
		var avatarFile sql.NullString
		if err := rows.Scan(&p.ID, &p.InvoiceID, &p.Period, &p.Amount, &p.Method, &p.HasProof, &p.Status,
			&p.Note, &p.ResidentName, &avatarFile, &p.RoomNumber, &p.CreatedAt); err != nil {
			return nil, err
		}
		p.ResidentAvatarURL = avatarURL(avatarFile)
		out = append(out, p)
	}
	return out, rows.Err()
}

// CreateResidentPayment: penghuni upload bukti transfer (status pending, menunggu konfirmasi).
func (s *Store) CreateResidentPayment(ctx context.Context, kosID, userID, invoiceID, amount int64, proofFile string) (int64, error) {
	var id int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var owner int64
		err := tx.QueryRowContext(ctx,
			`SELECT t.user_id FROM invoices i
			 JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
			 WHERE i.id = ? AND i.kos_id = ?`, invoiceID, kosID).Scan(&owner)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("tagihan tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if owner != userID {
			return Forbidden("ini bukan tagihan kamu")
		}
		st, err := loadInvoice(ctx, tx, kosID, invoiceID)
		if err != nil {
			return err
		}
		if !st.open() {
			return Conflict("tagihan ini sudah selesai atau dibatalkan")
		}
		if amount <= 0 || amount > st.remaining() {
			return Invalid("nominal pembayaran tidak valid (maksimal sisa tagihan)")
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO payments (kos_id, invoice_id, amount, method, proof_url, status)
			 VALUES (?, ?, ?, 'transfer', ?, 'pending')`, kosID, invoiceID, amount, proofFile)
		if err != nil {
			return err
		}
		id, err = res.LastInsertId()
		if err != nil {
			return err
		}
		return recalcInvoice(ctx, tx, kosID, invoiceID)
	})
	return id, err
}

// RecordCashPayment: pengelola mencatat pembayaran tunai, langsung terkonfirmasi.
func (s *Store) RecordCashPayment(ctx context.Context, kosID, invoiceID, userID, amount int64, note string) (int64, error) {
	var id int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		st, err := loadInvoice(ctx, tx, kosID, invoiceID)
		if err != nil {
			return err
		}
		if !st.open() {
			return Conflict("tagihan ini sudah selesai atau dibatalkan")
		}
		if amount <= 0 || amount > st.remaining() {
			return Invalid("nominal pembayaran tidak valid (maksimal sisa tagihan)")
		}
		res, err := tx.ExecContext(ctx,
			`INSERT INTO payments (kos_id, invoice_id, amount, method, note, status, confirmed_by, confirmed_at)
			 VALUES (?, ?, ?, 'cash', ?, 'confirmed', ?, NOW())`,
			kosID, invoiceID, amount, nullStr(note), userID)
		if err != nil {
			return err
		}
		id, err = res.LastInsertId()
		if err != nil {
			return err
		}
		return recalcInvoice(ctx, tx, kosID, invoiceID)
	})
	return id, err
}

func (s *Store) DecidePayment(ctx context.Context, kosID, paymentID, userID int64, confirm bool, note string) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var status string
		var invoiceID int64
		err := tx.QueryRowContext(ctx,
			`SELECT status, invoice_id FROM payments WHERE id = ? AND kos_id = ? FOR UPDATE`, paymentID, kosID).
			Scan(&status, &invoiceID)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("pembayaran tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "pending" {
			return Conflict("pembayaran ini sudah diputuskan")
		}
		next := "rejected"
		if confirm {
			next = "confirmed"
		}
		if _, err := tx.ExecContext(ctx,
			`UPDATE payments SET status = ?, note = COALESCE(?, note), confirmed_by = ?, confirmed_at = NOW()
			 WHERE id = ? AND kos_id = ?`, next, nullStr(strings.TrimSpace(note)), userID, paymentID, kosID); err != nil {
			return err
		}
		return recalcInvoice(ctx, tx, kosID, invoiceID)
	})
}

// PaymentProof mengembalikan nama file bukti dan id user pemilik tagihan (buat cek akses).
func (s *Store) PaymentProof(ctx context.Context, kosID, paymentID int64) (string, int64, error) {
	var file *string
	var owner int64
	err := s.DB.QueryRowContext(ctx,
		`SELECT p.proof_url, t.user_id FROM payments p
		 JOIN invoices i ON i.id = p.invoice_id AND i.kos_id = p.kos_id
		 JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
		 WHERE p.id = ? AND p.kos_id = ?`, paymentID, kosID).Scan(&file, &owner)
	if errors.Is(err, sql.ErrNoRows) {
		return "", 0, NotFound("pembayaran tidak ditemukan")
	}
	if err != nil {
		return "", 0, err
	}
	if file == nil || *file == "" {
		return "", 0, NotFound("pembayaran ini tidak punya bukti")
	}
	return *file, owner, nil
}
