package store

import (
	"context"
	"database/sql"
	"errors"
	"fmt"
	"strings"
	"time"
)

type PromotionSettings struct {
	Price               int64  `json:"price"`
	DurationDays        int    `json:"duration_days"`
	PaymentInstructions string `json:"payment_instructions"`
}

type KosPromotion struct {
	ID           int64   `json:"id"`
	KosID        int64   `json:"kos_id"`
	KosName      string  `json:"kos_name,omitempty"`
	OwnerName    string  `json:"owner_name,omitempty"`
	OwnerEmail   string  `json:"owner_email,omitempty"`
	Amount       int64   `json:"amount"`
	DurationDays int     `json:"duration_days"`
	Status       string  `json:"status"`
	Note         *string `json:"note"`
	HasProof     bool    `json:"has_proof"`
	CreatedAt    string  `json:"created_at"`
	DecidedAt    *string `json:"decided_at,omitempty"`
	ExpiresAt    *string `json:"expires_at,omitempty"`
	IsActive     bool    `json:"is_active"`
	Views        int64   `json:"views"`
	Clicks       int64   `json:"clicks"`
	TodayViews   int64   `json:"today_views"`
	TodayClicks  int64   `json:"today_clicks"`
	ownerID      int64
	proofFile    string
}

type KosPromotionOverview struct {
	Settings  PromotionSettings  `json:"settings"`
	Promotion *KosPromotion      `json:"promotion"`
	History   []KosPromotion     `json:"history"`
	Metrics   PromotionAnalytics `json:"metrics"`
}

type PromotionDailyMetric struct {
	Date        string `json:"date"`
	Submissions int64  `json:"submissions"`
	Views       int64  `json:"views"`
	Clicks      int64  `json:"clicks"`
}

type PromotionAnalytics struct {
	KosCount int64                  `json:"kos_count"`
	Total    int64                  `json:"total"`
	Pending  int64                  `json:"pending"`
	Approved int64                  `json:"approved"`
	Rejected int64                  `json:"rejected"`
	Active   int64                  `json:"active"`
	Views    int64                  `json:"views"`
	Clicks   int64                  `json:"clicks"`
	Daily    []PromotionDailyMetric `json:"daily"`
	Monthly  []PromotionDailyMetric `json:"monthly"`
}

func (s *Store) GetPromotionSettings(ctx context.Context) (PromotionSettings, error) {
	var settings PromotionSettings
	err := s.DB.QueryRowContext(ctx,
		`SELECT price, duration_days, payment_instructions
		 FROM kos_promotion_settings WHERE id = 1`).
		Scan(&settings.Price, &settings.DurationDays, &settings.PaymentInstructions)
	return settings, err
}

func (s *Store) UpdatePromotionPaymentInstructions(ctx context.Context, instructions string) error {
	instructions = strings.TrimSpace(instructions)
	if instructions == "" {
		return Invalid("instruksi pembayaran wajib diisi")
	}
	_, err := s.DB.ExecContext(ctx,
		`UPDATE kos_promotion_settings SET payment_instructions = ? WHERE id = 1`, instructions)
	return err
}

func (s *Store) KosPromotionOverview(ctx context.Context, kosID, userID int64) (KosPromotionOverview, error) {
	var overview KosPromotionOverview
	var isOwner bool
	if err := s.DB.QueryRowContext(ctx,
		`SELECT EXISTS(SELECT 1 FROM kos_members WHERE kos_id = ? AND user_id = ? AND role = 'owner')`,
		kosID, userID).Scan(&isOwner); err != nil {
		return overview, err
	}
	if !isOwner {
		return overview, Forbidden("hanya pemilik kos yang dapat mengelola promosi")
	}
	settings, err := s.GetPromotionSettings(ctx)
	if err != nil {
		return overview, err
	}
	overview.Settings = settings
	overview.Metrics, err = s.PromotionAnalytics(ctx, kosID)
	if err != nil {
		return overview, err
	}

	var promotion KosPromotion
	var note, decidedAt, expiresAt sql.NullString
	err = s.DB.QueryRowContext(ctx,
		`SELECT id, kos_id, amount, duration_days, status, admin_note, proof_file IS NOT NULL,
		        DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(decided_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(expires_at, '%Y-%m-%d %H:%i:%s'),
		        status = 'approved' AND expires_at > NOW()
		 FROM kos_promotions
		 WHERE kos_id = ?
		 ORDER BY id DESC LIMIT 1`, kosID).
		Scan(&promotion.ID, &promotion.KosID, &promotion.Amount, &promotion.DurationDays, &promotion.Status,
			&note, &promotion.HasProof, &promotion.CreatedAt, &decidedAt, &expiresAt, &promotion.IsActive)
	if errors.Is(err, sql.ErrNoRows) {
		return overview, nil
	}
	if err != nil {
		return overview, err
	}
	if note.Valid {
		promotion.Note = &note.String
	}
	if decidedAt.Valid {
		promotion.DecidedAt = &decidedAt.String
	}
	if expiresAt.Valid {
		promotion.ExpiresAt = &expiresAt.String
	}
	overview.Promotion = &promotion

	rows, err := s.DB.QueryContext(ctx,
		`SELECT p.id, p.kos_id, p.amount, p.duration_days, p.status, p.admin_note,
		        DATE_FORMAT(p.created_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(p.decided_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(p.expires_at, '%Y-%m-%d %H:%i:%s'),
		        p.status = 'approved' AND p.expires_at > NOW(),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='view'),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='click'),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='view' AND DATE(e.occurred_at)=CURDATE()),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='click' AND DATE(e.occurred_at)=CURDATE()),0)
		 FROM kos_promotions p
		 WHERE p.kos_id = ? ORDER BY p.created_at DESC, p.id DESC LIMIT 50`, kosID)
	if err != nil {
		return overview, err
	}
	defer rows.Close()
	overview.History = []KosPromotion{}
	for rows.Next() {
		var item KosPromotion
		var note, decidedAt, expiresAt sql.NullString
		if err := rows.Scan(&item.ID, &item.KosID, &item.Amount, &item.DurationDays, &item.Status,
			&note, &item.CreatedAt, &decidedAt, &expiresAt, &item.IsActive,
			&item.Views, &item.Clicks, &item.TodayViews, &item.TodayClicks); err != nil {
			return overview, err
		}
		if note.Valid {
			item.Note = &note.String
		}
		if decidedAt.Valid {
			item.DecidedAt = &decidedAt.String
		}
		if expiresAt.Valid {
			item.ExpiresAt = &expiresAt.String
		}
		overview.History = append(overview.History, item)
	}
	return overview, nil
}

func (s *Store) PromotionAnalytics(ctx context.Context, kosID int64) (PromotionAnalytics, error) {
	var metrics PromotionAnalytics
	var from, monthlyFrom string
	if err := s.DB.QueryRowContext(ctx,
		`SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '%Y-%m-%d')`).Scan(&from); err != nil {
		return metrics, err
	}
	if err := s.DB.QueryRowContext(ctx,
		`SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01')`).Scan(&monthlyFrom); err != nil {
		return metrics, err
	}

	var filter string
	var args []any
	if kosID != 0 {
		filter = ` WHERE kos_id = ?`
		args = append(args, kosID)
	}
	if err := s.DB.QueryRowContext(ctx,
		`SELECT COUNT(*), COUNT(DISTINCT kos_id),
		        COALESCE(SUM(status = 'pending'), 0),
		        COALESCE(SUM(status = 'approved'), 0),
		        COALESCE(SUM(status = 'rejected'), 0),
		        COALESCE(SUM(status = 'approved' AND expires_at > NOW()), 0)
		 FROM kos_promotions`+filter, args...).
		Scan(&metrics.Total, &metrics.KosCount, &metrics.Pending, &metrics.Approved, &metrics.Rejected, &metrics.Active); err != nil {
		return metrics, err
	}

	eventFilter := ""
	eventArgs := []any{}
	if kosID != 0 {
		eventFilter = ` AND p.kos_id = ?`
		eventArgs = append(eventArgs, kosID)
	}
	if err := s.DB.QueryRowContext(ctx,
		`SELECT COALESCE(SUM(e.event_type = 'view'), 0), COALESCE(SUM(e.event_type = 'click'), 0)
		 FROM kos_promotion_events e
		 JOIN kos_promotions p ON p.id = e.promotion_id
		 WHERE 1 = 1`+eventFilter, eventArgs...).
		Scan(&metrics.Views, &metrics.Clicks); err != nil {
		return metrics, err
	}

	start, err := time.Parse(dateLayout, from)
	if err != nil {
		return metrics, err
	}
	indices := make(map[string]int, 7)
	metrics.Daily = make([]PromotionDailyMetric, 7)
	for i := range metrics.Daily {
		date := start.AddDate(0, 0, i).Format(dateLayout)
		metrics.Daily[i].Date = date
		indices[date] = i
	}
	monthlyStart, err := time.Parse(dateLayout, monthlyFrom)
	if err != nil {
		return metrics, err
	}
	monthlyIndices := make(map[string]int, 12)
	metrics.Monthly = make([]PromotionDailyMetric, 12)
	for i := range metrics.Monthly {
		date := monthlyStart.AddDate(0, i, 0).Format("2006-01") + "-01"
		metrics.Monthly[i].Date = date
		monthlyIndices[date] = i
	}

	submissionFilter := ` WHERE created_at >= ?`
	submissionArgs := []any{from + " 00:00:00"}
	if kosID != 0 {
		submissionFilter += ` AND kos_id = ?`
		submissionArgs = append(submissionArgs, kosID)
	}
	rows, err := s.DB.QueryContext(ctx,
		`SELECT DATE_FORMAT(MIN(created_at), '%Y-%m-%d'), COUNT(*)
		 FROM kos_promotions`+submissionFilter+`
		 GROUP BY DATE(created_at)`, submissionArgs...)
	if err != nil {
		return metrics, err
	}
	for rows.Next() {
		var date string
		var count int64
		if err := rows.Scan(&date, &count); err != nil {
			rows.Close()
			return metrics, err
		}
		if index, ok := indices[date]; ok {
			metrics.Daily[index].Submissions = count
		}
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return metrics, err
	}
	if err := rows.Close(); err != nil {
		return metrics, err
	}

	eventDailyFilter := ` WHERE e.occurred_at >= ?`
	eventDailyArgs := []any{from + " 00:00:00"}
	if kosID != 0 {
		eventDailyFilter += ` AND p.kos_id = ?`
		eventDailyArgs = append(eventDailyArgs, kosID)
	}
	rows, err = s.DB.QueryContext(ctx,
		`SELECT DATE_FORMAT(MIN(e.occurred_at), '%Y-%m-%d'),
		        COALESCE(SUM(e.event_type = 'view'), 0),
		        COALESCE(SUM(e.event_type = 'click'), 0)
		 FROM kos_promotion_events e
		 JOIN kos_promotions p ON p.id = e.promotion_id`+eventDailyFilter+`
		 GROUP BY DATE(e.occurred_at)`, eventDailyArgs...)
	if err != nil {
		return metrics, err
	}
	defer rows.Close()
	for rows.Next() {
		var date string
		var views, clicks int64
		if err := rows.Scan(&date, &views, &clicks); err != nil {
			return metrics, err
		}
		if index, ok := indices[date]; ok {
			metrics.Daily[index].Views = views
			metrics.Daily[index].Clicks = clicks
		}
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return metrics, err
	}
	if err := rows.Close(); err != nil {
		return metrics, err
	}

	monthlySubmissionArgs := []any{monthlyFrom + " 00:00:00"}
	monthlySubmissionFilter := ` WHERE created_at >= ?`
	if kosID != 0 {
		monthlySubmissionFilter += ` AND kos_id = ?`
		monthlySubmissionArgs = append(monthlySubmissionArgs, kosID)
	}
	rows, err = s.DB.QueryContext(ctx,
		`SELECT DATE_FORMAT(MIN(created_at), '%Y-%m-01'), COUNT(*)
		 FROM kos_promotions`+monthlySubmissionFilter+`
		 GROUP BY YEAR(created_at), MONTH(created_at)`, monthlySubmissionArgs...)
	if err != nil {
		return metrics, err
	}
	for rows.Next() {
		var date string
		var count int64
		if err := rows.Scan(&date, &count); err != nil {
			rows.Close()
			return metrics, err
		}
		if index, ok := monthlyIndices[date]; ok {
			metrics.Monthly[index].Submissions = count
		}
	}
	if err := rows.Err(); err != nil {
		rows.Close()
		return metrics, err
	}
	if err := rows.Close(); err != nil {
		return metrics, err
	}

	monthlyEventArgs := []any{monthlyFrom + " 00:00:00"}
	monthlyEventFilter := ` WHERE e.occurred_at >= ?`
	if kosID != 0 {
		monthlyEventFilter += ` AND p.kos_id = ?`
		monthlyEventArgs = append(monthlyEventArgs, kosID)
	}
	rows, err = s.DB.QueryContext(ctx,
		`SELECT DATE_FORMAT(MIN(e.occurred_at), '%Y-%m-01'),
		        COALESCE(SUM(e.event_type = 'view'), 0),
		        COALESCE(SUM(e.event_type = 'click'), 0)
		 FROM kos_promotion_events e
		 JOIN kos_promotions p ON p.id = e.promotion_id`+monthlyEventFilter+`
		 GROUP BY YEAR(e.occurred_at), MONTH(e.occurred_at)`, monthlyEventArgs...)
	if err != nil {
		return metrics, err
	}
	defer rows.Close()
	for rows.Next() {
		var date string
		var views, clicks int64
		if err := rows.Scan(&date, &views, &clicks); err != nil {
			return metrics, err
		}
		if index, ok := monthlyIndices[date]; ok {
			metrics.Monthly[index].Views = views
			metrics.Monthly[index].Clicks = clicks
		}
	}
	return metrics, rows.Err()
}

func (s *Store) SubmitKosPromotion(ctx context.Context, kosID, userID int64, proofFile string) (int64, error) {
	var promotionID int64
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var status string
		var listed bool
		if err := tx.QueryRowContext(ctx,
			`SELECT status, is_listed FROM kos WHERE id = ? FOR UPDATE`, kosID).
			Scan(&status, &listed); err != nil {
			if errors.Is(err, sql.ErrNoRows) {
				return NotFound("kos tidak ditemukan")
			}
			return err
		}
		if status != "verified" || !listed {
			return Conflict("promosi hanya tersedia untuk kos terverifikasi yang tampil di publik")
		}

		var isOwner bool
		if err := tx.QueryRowContext(ctx,
			`SELECT EXISTS(SELECT 1 FROM kos_members WHERE kos_id = ? AND user_id = ? AND role = 'owner')`,
			kosID, userID).Scan(&isOwner); err != nil {
			return err
		}
		if !isOwner {
			return Forbidden("hanya pemilik kos yang dapat mengajukan promosi")
		}

		var settings PromotionSettings
		if err := tx.QueryRowContext(ctx,
			`SELECT price, duration_days, payment_instructions
			 FROM kos_promotion_settings WHERE id = 1 FOR UPDATE`).
			Scan(&settings.Price, &settings.DurationDays, &settings.PaymentInstructions); err != nil {
			return err
		}
		if strings.TrimSpace(settings.PaymentInstructions) == "" {
			return Conflict("instruksi pembayaran promosi belum disiapkan admin platform")
		}

		var existing int
		if err := tx.QueryRowContext(ctx,
			`SELECT COUNT(*) FROM kos_promotions
			 WHERE kos_id = ? AND (status = 'pending' OR (status = 'approved' AND expires_at > NOW()))`,
			kosID).Scan(&existing); err != nil {
			return err
		}
		if existing > 0 {
			return Conflict("kos sudah memiliki pengajuan promosi yang menunggu atau promosi aktif")
		}

		res, err := tx.ExecContext(ctx,
			`INSERT INTO kos_promotions (kos_id, owner_id, amount, duration_days, proof_file, status)
			 VALUES (?, ?, ?, ?, ?, 'pending')`,
			kosID, userID, settings.Price, settings.DurationDays, proofFile)
		if err != nil {
			return err
		}
		promotionID, err = res.LastInsertId()
		return err
	})
	return promotionID, err
}

func (s *Store) PendingKosPromotions(ctx context.Context) ([]KosPromotion, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT p.id, p.kos_id, k.name, p.owner_id, u.name, u.email,
		        p.amount, p.duration_days, p.status, p.admin_note, p.proof_file IS NOT NULL,
		        DATE_FORMAT(p.created_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(p.decided_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(p.starts_at, '%Y-%m-%d %H:%i:%s'),
		        DATE_FORMAT(p.expires_at, '%Y-%m-%d %H:%i:%s'),
		        p.status = 'approved' AND p.expires_at > NOW(),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='view'),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='click'),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='view' AND DATE(e.occurred_at)=CURDATE()),0),
		        COALESCE((SELECT COUNT(*) FROM kos_promotion_events e WHERE e.promotion_id=p.id AND e.event_type='click' AND DATE(e.occurred_at)=CURDATE()),0)
		 FROM kos_promotions p
		 JOIN kos k ON k.id = p.kos_id
		 JOIN users u ON u.id = p.owner_id
		 ORDER BY p.created_at DESC, p.id DESC`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []KosPromotion{}
	for rows.Next() {
		var promotion KosPromotion
		var note, decidedAt, startsAt, expiresAt sql.NullString
		if err := rows.Scan(&promotion.ID, &promotion.KosID, &promotion.KosName, &promotion.ownerID,
			&promotion.OwnerName, &promotion.OwnerEmail, &promotion.Amount, &promotion.DurationDays,
			&promotion.Status, &note, &promotion.HasProof, &promotion.CreatedAt,
			&decidedAt, &startsAt, &expiresAt, &promotion.IsActive,
			&promotion.Views, &promotion.Clicks, &promotion.TodayViews, &promotion.TodayClicks); err != nil {
			return nil, err
		}
		if note.Valid {
			promotion.Note = &note.String
		}
		if decidedAt.Valid {
			promotion.DecidedAt = &decidedAt.String
		}
		if startsAt.Valid {
			start := startsAt.String
			_ = start
		}
		if expiresAt.Valid {
			promotion.ExpiresAt = &expiresAt.String
		}
		out = append(out, promotion)
	}
	return out, rows.Err()
}

func (s *Store) KosPromotionProof(ctx context.Context, promotionID int64) (string, error) {
	var file string
	err := s.DB.QueryRowContext(ctx,
		`SELECT proof_file FROM kos_promotions WHERE id = ?`, promotionID).Scan(&file)
	if errors.Is(err, sql.ErrNoRows) {
		return "", NotFound("pengajuan promosi tidak ditemukan")
	}
	return file, err
}

func (s *Store) RecordPromotionEventBySlug(ctx context.Context, slug, eventType string) error {
	if eventType != "view" && eventType != "click" {
		return Invalid("jenis event promosi tidak valid")
	}
	_, err := s.DB.ExecContext(ctx,
		`INSERT INTO kos_promotion_events (promotion_id, event_type)
		 SELECT p.id, ?
		 FROM kos_promotions p
		 JOIN kos k ON k.id = p.kos_id
		 WHERE k.slug = ? AND p.status = 'approved' AND p.expires_at > NOW()
		 ORDER BY p.id DESC LIMIT 1`, eventType, slug)
	return err
}

func (s *Store) DecideKosPromotion(ctx context.Context, promotionID, adminID int64, approve bool, note string) (*Delivery, error) {
	var delivery *Delivery
	err := s.inTx(ctx, func(tx *sql.Tx) error {
		var promotion KosPromotion
		var kosStatus string
		var listed bool
		err := tx.QueryRowContext(ctx,
			`SELECT p.kos_id, p.owner_id, p.duration_days, p.status, k.status, k.is_listed
			 FROM kos_promotions p JOIN kos k ON k.id = p.kos_id
			 WHERE p.id = ? FOR UPDATE`, promotionID).
			Scan(&promotion.KosID, &promotion.ownerID, &promotion.DurationDays, &promotion.Status, &kosStatus, &listed)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("pengajuan promosi tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if promotion.Status != "pending" {
			return Conflict("pengajuan promosi ini sudah diputuskan")
		}
		if approve && (kosStatus != "verified" || !listed) {
			return Conflict("kos harus tetap terverifikasi dan tampil di publik saat promosi disetujui")
		}

		nextStatus := "rejected"
		if approve {
			nextStatus = "approved"
			_, err = tx.ExecContext(ctx,
				`UPDATE kos_promotions
				 SET status = ?, admin_note = ?, decided_by = ?, decided_at = NOW(),
				     starts_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL duration_days DAY)
				 WHERE id = ?`, nextStatus, nullStr(note), adminID, promotionID)
		} else {
			_, err = tx.ExecContext(ctx,
				`UPDATE kos_promotions
				 SET status = ?, admin_note = ?, decided_by = ?, decided_at = NOW()
				 WHERE id = ?`, nextStatus, nullStr(note), adminID, promotionID)
		}
		if err != nil {
			return err
		}

		title := "Pengajuan promosi ditolak"
		body := "Pengajuan Pilihan KosKu ditolak."
		if approve {
			title = "Promosi Pilihan KosKu aktif"
			body = fmt.Sprintf("Promosi kos aktif selama %d hari.", promotion.DurationDays)
		}
		n, err := insertNotificationTx(ctx, tx, promotion.ownerID, promotion.KosID, "request",
			title, body, fmt.Sprintf("/kos/%d/dashboard", promotion.KosID))
		if err != nil {
			return err
		}
		var unread int64
		if err := tx.QueryRowContext(ctx,
			`SELECT COALESCE(SUM(qty), 0) FROM notifications WHERE user_id = ? AND is_read = 0`,
			promotion.ownerID).Scan(&unread); err != nil {
			return err
		}
		delivery = &Delivery{UserID: promotion.ownerID, Notification: n, Unread: unread}
		return nil
	})
	return delivery, err
}
