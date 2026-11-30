package store

import (
	"context"
	"database/sql"
	"strings"
	"time"
)

type Announcement struct {
	ID              int64              `json:"id"`
	Title           string             `json:"title"`
	Body            string             `json:"body"`
	Author          string             `json:"author"`
	AuthorAvatarURL *string            `json:"author_avatar_url"`
	CreatedAt       string             `json:"created_at"`
	EditHistory     []AnnouncementEdit `json:"edit_history,omitempty"`
}

type AnnouncementEdit struct {
	Editor        string `json:"editor"`
	EditedAt      string `json:"edited_at"`
	PreviousTitle string `json:"previous_title"`
	PreviousBody  string `json:"previous_body"`
}

type AnnouncementInput struct {
	Title string `json:"title" binding:"required,max=150"`
	Body  string `json:"body" binding:"required"`
}

func (s *Store) ListAnnouncements(ctx context.Context, kosID int64) ([]Announcement, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT a.id, a.title, a.body, u.name, u.avatar_file, a.created_at
		 FROM announcements a JOIN users u ON u.id = a.author_id
		 WHERE a.kos_id = ? ORDER BY a.id DESC LIMIT 100`, kosID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Announcement{}
	for rows.Next() {
		var a Announcement
		var avatarFile sql.NullString
		if err := rows.Scan(&a.ID, &a.Title, &a.Body, &a.Author, &avatarFile, &a.CreatedAt); err != nil {
			return nil, err
		}
		a.AuthorAvatarURL = avatarURL(avatarFile)
		out = append(out, a)
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return nil, err
	}
	if err := rows.Close(); err != nil {
		return nil, err
	}

	historyRows, err := s.DB.QueryContext(ctx,
		`SELECT e.announcement_id, u.name, DATE_FORMAT(e.edited_at, '%Y-%m-%d %H:%i:%s'), e.previous_title, e.previous_body
		 FROM announcement_edits e
		 JOIN announcements a ON a.id = e.announcement_id
		 JOIN users u ON u.id = e.editor_id
		 WHERE a.kos_id = ? ORDER BY e.id DESC`, kosID)
	if err != nil {
		return nil, err
	}
	defer historyRows.Close()
	byID := make(map[int64]*Announcement, len(out))
	for i := range out {
		byID[out[i].ID] = &out[i]
	}
	for historyRows.Next() {
		var id int64
		edit := AnnouncementEdit{}
		if err := historyRows.Scan(&id, &edit.Editor, &edit.EditedAt, &edit.PreviousTitle, &edit.PreviousBody); err != nil {
			return nil, err
		}
		if announcement := byID[id]; announcement != nil {
			announcement.EditHistory = append(announcement.EditHistory, edit)
		}
	}
	return out, historyRows.Err()
}

func (s *Store) CreateAnnouncement(ctx context.Context, kosID, authorID int64, in AnnouncementInput) (int64, error) {
	if strings.TrimSpace(in.Title) == "" || strings.TrimSpace(in.Body) == "" {
		return 0, Invalid("judul dan isi wajib diisi")
	}
	res, err := s.DB.ExecContext(ctx,
		`INSERT INTO announcements (kos_id, author_id, title, body) VALUES (?, ?, ?, ?)`,
		kosID, authorID, strings.TrimSpace(in.Title), strings.TrimSpace(in.Body))
	if err != nil {
		return 0, err
	}
	return res.LastInsertId()
}

func (s *Store) UpdateAnnouncement(ctx context.Context, kosID, id, editorID int64, in AnnouncementInput) error {
	title, body := strings.TrimSpace(in.Title), strings.TrimSpace(in.Body)
	if title == "" || body == "" {
		return Invalid("judul dan isi wajib diisi")
	}
	return s.inTx(ctx, func(tx *sql.Tx) error {
		res, err := tx.ExecContext(ctx,
			`INSERT INTO announcement_edits (announcement_id, editor_id, previous_title, previous_body)
			 SELECT id, ?, title, body FROM announcements WHERE id = ? AND kos_id = ?`,
			editorID, id, kosID)
		if err != nil {
			return err
		}
		n, err := res.RowsAffected()
		if err != nil {
			return err
		}
		if n == 0 {
			return NotFound("pengumuman tidak ditemukan")
		}
		_, err = tx.ExecContext(ctx,
			`UPDATE announcements SET title = ?, body = ? WHERE id = ? AND kos_id = ?`,
			title, body, id, kosID)
		return err
	})
}

func (s *Store) DeleteAnnouncement(ctx context.Context, kosID, id int64) error {
	res, err := s.DB.ExecContext(ctx, `DELETE FROM announcements WHERE id = ? AND kos_id = ?`, id, kosID)
	if err != nil {
		return err
	}
	n, err := res.RowsAffected()
	if err != nil {
		return err
	}
	if n == 0 {
		return NotFound("pengumuman tidak ditemukan")
	}
	return nil
}

type Summary struct {
	RoomsTotal         int64         `json:"rooms_total"`
	RoomsOccupied      int64         `json:"rooms_occupied"`
	ExpectedThisMonth  int64         `json:"expected_this_month"`
	CollectedThisMonth int64         `json:"collected_this_month"`
	OverdueCount       int64         `json:"overdue_count"`
	PendingPayments    int64         `json:"pending_payments"`
	PendingInvoices    int64         `json:"pending_invoices"`
	PendingAdjustments int64         `json:"pending_adjustments"`
	PendingRequests    int64         `json:"pending_requests"`
	ExpiringSoon       int64         `json:"expiring_soon"`
	Monthly            []MonthlyStat `json:"monthly"`
}

type MonthlyStat struct {
	Period    string `json:"period"`
	Expected  int64  `json:"expected"`
	Collected int64  `json:"collected"`
}

func (s *Store) Summary(ctx context.Context, kosID int64) (Summary, error) {
	var sm Summary
	items := []struct {
		dst *int64
		q   string
	}{
		{&sm.RoomsTotal, `SELECT COUNT(*) FROM rooms WHERE kos_id = ?`},
		{&sm.RoomsOccupied, `SELECT COUNT(*) FROM tenancies WHERE kos_id = ? AND status = 'active'`},
		{&sm.ExpectedThisMonth, `SELECT COALESCE(SUM(i.amount), 0) FROM invoices i
			JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
			WHERE i.kos_id = ? AND t.status = 'active' AND i.status <> 'cancelled'
			  AND i.period = DATE_FORMAT(CURDATE(), '%Y-%m-01')`},
		{&sm.CollectedThisMonth, `SELECT COALESCE(SUM(amount), 0) FROM payments
			WHERE kos_id = ? AND status = 'confirmed' AND confirmed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')`},
		{&sm.OverdueCount, `SELECT COUNT(*) FROM invoices i
			JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
			WHERE i.kos_id = ? AND t.status = 'active'
			  AND i.status IN ('unpaid','pending_verification','partial')
			  AND COALESCE(i.promised_date, i.due_date) < CURDATE()`},
		{&sm.PendingInvoices, `SELECT COUNT(*) FROM invoices i WHERE i.kos_id = ? AND ` + invoiceNeedsAttention},
		{&sm.PendingPayments, `SELECT COUNT(*) FROM payments WHERE kos_id = ? AND status = 'pending'`},
		{&sm.PendingAdjustments, `SELECT COUNT(*) FROM invoice_adjustments WHERE kos_id = ? AND status = 'pending'`},
		{&sm.PendingRequests, `SELECT COUNT(*) FROM tenancy_requests WHERE kos_id = ? AND status = 'pending'`},
		{&sm.ExpiringSoon, `SELECT COUNT(*) FROM tenancies
			WHERE kos_id = ? AND status = 'active' AND end_date IS NOT NULL
			  AND end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)`},
	}
	for _, it := range items {
		n, err := s.scalar(ctx, it.q, kosID)
		if err != nil {
			return sm, err
		}
		*it.dst = n
	}
	monthly := make(map[string]*MonthlyStat, 6)
	now := time.Now()
	currentMonth := time.Date(now.Year(), now.Month(), 1, 0, 0, 0, 0, now.Location())
	for i := 5; i >= 0; i-- {
		date := currentMonth.AddDate(0, -i, 0)
		period := date.Format("2006-01")
		monthly[period] = &MonthlyStat{Period: period}
	}
	rows, err := s.DB.QueryContext(ctx,
		`SELECT period, SUM(expected), SUM(collected)
		 FROM (
		   SELECT DATE_FORMAT(period, '%Y-%m') AS period, SUM(amount) AS expected, 0 AS collected
		   FROM invoices
		   WHERE kos_id = ? AND status <> 'cancelled'
		     AND period >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
		   GROUP BY DATE_FORMAT(period, '%Y-%m')
		   UNION ALL
		   SELECT DATE_FORMAT(confirmed_at, '%Y-%m') AS period, 0 AS expected, SUM(amount) AS collected
		   FROM payments
		   WHERE kos_id = ? AND status = 'confirmed'
		     AND confirmed_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
		   GROUP BY DATE_FORMAT(confirmed_at, '%Y-%m')
		 ) activity
		 GROUP BY period`, kosID, kosID)
	if err != nil {
		return sm, err
	}
	for rows.Next() {
		var period string
		var expected, collected int64
		if err := rows.Scan(&period, &expected, &collected); err != nil {
			rows.Close()
			return sm, err
		}
		if stat := monthly[period]; stat != nil {
			stat.Expected += expected
			stat.Collected += collected
		}
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return sm, err
	}
	if err := rows.Close(); err != nil {
		return sm, err
	}
	sm.Monthly = make([]MonthlyStat, 0, len(monthly))
	for i := 5; i >= 0; i-- {
		period := currentMonth.AddDate(0, -i, 0).Format("2006-01")
		sm.Monthly = append(sm.Monthly, *monthly[period])
	}
	return sm, nil
}
