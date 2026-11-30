package store

import (
	"context"
	"database/sql"
	"errors"
)

type KosSummary struct {
	ID         int64  `json:"id"`
	Name       string `json:"name"`
	City       string `json:"city"`
	Status     string `json:"status"`
	Role       string `json:"role"`
	AlertCount int64  `json:"alert_count"`
}

type Kos struct {
	ID           int64    `json:"id"`
	Name         string   `json:"name"`
	Slug         string   `json:"slug"`
	Description  *string  `json:"description"`
	Address      string   `json:"address"`
	City         string   `json:"city"`
	District     *string  `json:"district"`
	GenderType   string   `json:"gender_type"`
	Rules        *string  `json:"rules"`
	Facilities   []string `json:"facilities"`
	ContactPhone *string  `json:"contact_phone"`
	Latitude     *float64 `json:"latitude"`
	Longitude    *float64 `json:"longitude"`
	Status       string   `json:"status"`
	IsListed     bool     `json:"is_listed"`
}

type KosInput struct {
	Name         string   `json:"name" binding:"required,max=150"`
	Description  string   `json:"description"`
	Address      string   `json:"address" binding:"required,max=255"`
	City         string   `json:"city" binding:"required,max=100"`
	District     string   `json:"district" binding:"max=100"`
	GenderType   string   `json:"gender_type" binding:"omitempty,oneof=putra putri campur"`
	Rules        string   `json:"rules"`
	Facilities   []string `json:"facilities"` // nil = tidak diubah; [] = kosongkan
	ContactPhone string   `json:"contact_phone" binding:"max=20"`
	Latitude     *float64 `json:"latitude"`
	Longitude    *float64 `json:"longitude"`
}

type KosRegistrationRequest struct {
	ID           int64    `json:"id"`
	KosID        int64    `json:"kos_id"`
	KosName      string   `json:"kos_name"`
	City         string   `json:"city"`
	Address      string   `json:"address"`
	Description  *string  `json:"description"`
	GenderType   string   `json:"gender_type"`
	ContactPhone *string  `json:"contact_phone"`
	Latitude     *float64 `json:"latitude"`
	Longitude    *float64 `json:"longitude"`
	ApplicantID  int64    `json:"applicant_id"`
	Applicant    string   `json:"applicant"`
	Email        string   `json:"email"`
	Status       string   `json:"status"`
	ReviewNote   *string  `json:"review_note"`
	CreatedAt    string   `json:"created_at"`
}

type PlatformKos struct {
	ID           int64    `json:"id"`
	Name         string   `json:"name"`
	Slug         string   `json:"slug"`
	Address      string   `json:"address"`
	City         string   `json:"city"`
	District     *string  `json:"district"`
	Description  *string  `json:"description"`
	GenderType   string   `json:"gender_type"`
	ContactPhone *string  `json:"contact_phone"`
	Latitude     *float64 `json:"latitude"`
	Longitude    *float64 `json:"longitude"`
	Status       string   `json:"status"`
	IsListed     bool     `json:"is_listed"`
	IsFeatured   bool     `json:"is_featured"`
	ContactName  string   `json:"contact_name"`
	ContactEmail string   `json:"contact_email"`
	CreatedAt    string   `json:"created_at"`
}

func (s *Store) KosRegistrationRequestCount(ctx context.Context) (int64, error) {
	return s.scalar(ctx, `SELECT
		(SELECT COUNT(*) FROM kos_registration_requests WHERE status = 'pending') +
		(SELECT COUNT(*) FROM kos_promotions WHERE status = 'pending')`)
}

func (s *Store) PlatformKosList(ctx context.Context) ([]PlatformKos, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT k.id, k.name, k.slug, k.address, k.city, k.district, k.description, k.gender_type,
		        k.contact_phone, k.latitude, k.longitude, k.status, k.is_listed,
		        EXISTS(SELECT 1 FROM kos_promotions p
		               WHERE p.kos_id = k.id AND p.status = 'approved' AND p.expires_at > NOW()),
		        COALESCE(owner.name, applicant.name, ''), COALESCE(owner.email, applicant.email, ''),
		        DATE_FORMAT(k.created_at, '%Y-%m-%d %H:%i:%s')
		 FROM kos k
		 LEFT JOIN kos_members km ON km.kos_id = k.id AND km.role = 'owner'
		 LEFT JOIN users owner ON owner.id = km.user_id
		 LEFT JOIN kos_registration_requests req ON req.kos_id = k.id
		 LEFT JOIN users applicant ON applicant.id = req.applicant_id
		 ORDER BY k.created_at DESC, k.id DESC`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []PlatformKos{}
	for rows.Next() {
		var k PlatformKos
		if err := rows.Scan(&k.ID, &k.Name, &k.Slug, &k.Address, &k.City, &k.District, &k.Description,
			&k.GenderType, &k.ContactPhone, &k.Latitude, &k.Longitude, &k.Status, &k.IsListed, &k.IsFeatured,
			&k.ContactName, &k.ContactEmail, &k.CreatedAt); err != nil {
			return nil, err
		}
		out = append(out, k)
	}
	return out, rows.Err()
}

func (s *Store) MyKos(ctx context.Context, userID int64) ([]KosSummary, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT k.id, k.name, k.city, k.status, m.role,
		        COALESCE((SELECT SUM(n.qty) FROM notifications n
		                  WHERE n.user_id = m.user_id AND n.kos_id = k.id AND n.is_read = 0
		                    AND n.type IN ('chat', 'announcement')), 0) +
		        CASE WHEN m.role IN ('owner', 'manager') THEN
		          (SELECT COUNT(*) FROM payments p WHERE p.kos_id = k.id AND p.status = 'pending') +
		          (SELECT COUNT(*) FROM invoice_adjustments a WHERE a.kos_id = k.id AND a.status = 'pending') +
		          (SELECT COUNT(*) FROM tenancy_requests r WHERE r.kos_id = k.id AND r.status = 'pending') +
		          (SELECT COUNT(*) FROM invoices i WHERE i.kos_id = k.id AND `+invoiceNeedsAttention+`)
		        ELSE 0 END AS alert_count
		 FROM kos_members m JOIN kos k ON k.id = m.kos_id
		 WHERE m.user_id = ?
		   AND (m.role IN ('owner','manager')
		        OR EXISTS (SELECT 1 FROM tenancies t
		                   WHERE t.kos_id = m.kos_id AND t.user_id = m.user_id AND t.status = 'active'))
		 ORDER BY k.name`, userID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []KosSummary{}
	for rows.Next() {
		var k KosSummary
		if err := rows.Scan(&k.ID, &k.Name, &k.City, &k.Status, &k.Role, &k.AlertCount); err != nil {
			return nil, err
		}
		out = append(out, k)
	}
	return out, rows.Err()
}

func (s *Store) MyKosRequests(ctx context.Context, userID int64) ([]KosRegistrationRequest, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT r.id, k.id, k.name, k.city, k.address, k.description, k.gender_type, k.contact_phone,
		        k.latitude, k.longitude, r.applicant_id, u.name, u.email,
		        r.status, r.review_note, r.created_at
		 FROM kos_registration_requests r
		 JOIN kos k ON k.id = r.kos_id
		 JOIN users u ON u.id = r.applicant_id
		 WHERE r.applicant_id = ? ORDER BY r.id DESC`, userID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []KosRegistrationRequest{}
	for rows.Next() {
		var r KosRegistrationRequest
		if err := rows.Scan(&r.ID, &r.KosID, &r.KosName, &r.City, &r.Address, &r.Description, &r.GenderType,
			&r.ContactPhone, &r.Latitude, &r.Longitude, &r.ApplicantID, &r.Applicant, &r.Email,
			&r.Status, &r.ReviewNote, &r.CreatedAt); err != nil {
			return nil, err
		}
		out = append(out, r)
	}
	return out, rows.Err()
}

func (s *Store) KosRegistrationRequests(ctx context.Context) ([]KosRegistrationRequest, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT r.id, k.id, k.name, k.city, k.address, k.description, k.gender_type, k.contact_phone,
		        k.latitude, k.longitude, r.applicant_id, u.name, u.email,
		        r.status, r.review_note, r.created_at
		 FROM kos_registration_requests r
		 JOIN kos k ON k.id = r.kos_id
		 JOIN users u ON u.id = r.applicant_id
		 WHERE r.status = 'pending' ORDER BY r.created_at, r.id`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []KosRegistrationRequest{}
	for rows.Next() {
		var r KosRegistrationRequest
		if err := rows.Scan(&r.ID, &r.KosID, &r.KosName, &r.City, &r.Address, &r.Description, &r.GenderType,
			&r.ContactPhone, &r.Latitude, &r.Longitude, &r.ApplicantID, &r.Applicant, &r.Email,
			&r.Status, &r.ReviewNote, &r.CreatedAt); err != nil {
			return nil, err
		}
		out = append(out, r)
	}
	return out, rows.Err()
}

func (s *Store) DecideKosRegistration(ctx context.Context, requestID, adminID int64, approve bool, note string) error {
	return s.inTx(ctx, func(tx *sql.Tx) error {
		var kosID, applicantID int64
		var status string
		err := tx.QueryRowContext(ctx,
			`SELECT kos_id, applicant_id, status FROM kos_registration_requests WHERE id = ? FOR UPDATE`,
			requestID).Scan(&kosID, &applicantID, &status)
		if errors.Is(err, sql.ErrNoRows) {
			return NotFound("pengajuan kos tidak ditemukan")
		}
		if err != nil {
			return err
		}
		if status != "pending" {
			return Conflict("pengajuan kos ini sudah diputuskan")
		}
		if adminID == applicantID {
			return Forbidden("pengajuan kos tidak bisa disetujui oleh pemohon sendiri")
		}
		result := "rejected"
		kosStatus := "rejected"
		if approve {
			result = "approved"
			kosStatus = "verified"
			if _, err := tx.ExecContext(ctx,
				`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'owner')`,
				kosID, applicantID); err != nil {
				return err
			}
		}
		if _, err := tx.ExecContext(ctx,
			`UPDATE kos_registration_requests
			 SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW()
			 WHERE id = ?`, result, nullStr(note), adminID, requestID); err != nil {
			return err
		}
		_, err = tx.ExecContext(ctx, `UPDATE kos SET status = ?, is_listed = ? WHERE id = ?`,
			kosStatus, approve, kosID)
		return err
	})
}

// CreateKos records a pending application; owner access is granted only after admin approval.
func (s *Store) CreateKos(ctx context.Context, ownerID int64, in KosInput) (int64, error) {
	if (in.Latitude == nil) != (in.Longitude == nil) {
		return 0, Invalid("latitude dan longitude harus diisi bersamaan")
	}
	if in.Latitude != nil && (*in.Latitude < -90 || *in.Latitude > 90 || *in.Longitude < -180 || *in.Longitude > 180) {
		return 0, Invalid("koordinat lokasi tidak valid")
	}
	gender := in.GenderType
	if gender == "" {
		gender = "campur"
	}
	facilities, err := facilitiesArg(in.Facilities)
	if err != nil {
		return 0, err
	}
	var id int64
	for attempt := 0; attempt < 3; attempt++ {
		slug := slugify(in.Name) + "-" + randHex(3)
		err := s.inTx(ctx, func(tx *sql.Tx) error {
			res, err := tx.ExecContext(ctx,
				`INSERT INTO kos (name, slug, description, address, city, district, latitude, longitude,
				                  gender_type, rules, contact_phone, status, facilities)
				 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)`,
				in.Name, slug, nullStr(in.Description), in.Address, in.City, nullStr(in.District),
				in.Latitude, in.Longitude, gender, nullStr(in.Rules), nullStr(in.ContactPhone), facilities)
			if err != nil {
				return err
			}
			id, err = res.LastInsertId()
			if err != nil {
				return err
			}
			_, err = tx.ExecContext(ctx,
				`INSERT INTO kos_registration_requests (kos_id, applicant_id) VALUES (?, ?)`, id, ownerID)
			return err
		})
		if err == nil {
			return id, nil
		}
		if !isDup(err) {
			return 0, err
		}
	}
	return 0, Conflict("gagal membuat slug unik, coba lagi")
}

func (s *Store) GetKos(ctx context.Context, kosID int64) (Kos, error) {
	var k Kos
	var fac sql.NullString
	err := s.DB.QueryRowContext(ctx,
		`SELECT id, name, slug, description, address, city, district, gender_type, rules, contact_phone,
		        latitude, longitude, status, is_listed, facilities
		 FROM kos WHERE id = ?`, kosID).
		Scan(&k.ID, &k.Name, &k.Slug, &k.Description, &k.Address, &k.City, &k.District,
			&k.GenderType, &k.Rules, &k.ContactPhone, &k.Latitude, &k.Longitude, &k.Status, &k.IsListed, &fac)
	if errors.Is(err, sql.ErrNoRows) {
		return k, NotFound("kos tidak ditemukan")
	}
	k.Facilities = decodeFacilities(fac)
	return k, err
}

func (s *Store) UpdateKos(ctx context.Context, kosID int64, in KosInput) error {
	if (in.Latitude == nil) != (in.Longitude == nil) {
		return Invalid("latitude dan longitude harus diisi bersamaan")
	}
	if in.Latitude != nil && (*in.Latitude < -90 || *in.Latitude > 90 || *in.Longitude < -180 || *in.Longitude > 180) {
		return Invalid("koordinat lokasi tidak valid")
	}
	gender := in.GenderType
	if gender == "" {
		gender = "campur"
	}
	facilities, err := facilitiesArg(in.Facilities)
	if err != nil {
		return err
	}
	_, err = s.DB.ExecContext(ctx,
		`UPDATE kos SET name=?, description=?, address=?, city=?, district=?,
		                  latitude=COALESCE(?, latitude), longitude=COALESCE(?, longitude),
		                  gender_type=?, rules=?, contact_phone=?, facilities=COALESCE(?, facilities)
		 WHERE id=?`,
		in.Name, nullStr(in.Description), in.Address, in.City, nullStr(in.District),
		in.Latitude, in.Longitude, gender, nullStr(in.Rules), nullStr(in.ContactPhone), facilities, kosID)
	return err
}

// MemberRole mengembalikan role user di kos tertentu, atau "" kalau bukan anggota.
func (s *Store) MemberRole(ctx context.Context, kosID, userID int64) (string, error) {
	var role string
	err := s.DB.QueryRowContext(ctx,
		`SELECT m.role FROM kos_members m
		 WHERE m.kos_id = ? AND m.user_id = ?
		   AND (m.role IN ('owner','manager')
		        OR EXISTS (SELECT 1 FROM tenancies t
		                   WHERE t.kos_id = m.kos_id AND t.user_id = m.user_id AND t.status = 'active'))`,
		kosID, userID).Scan(&role)
	if errors.Is(err, sql.ErrNoRows) {
		return "", nil
	}
	return role, err
}
