package store

import (
	"context"
	"database/sql"
	"errors"
	"math"
	"sort"
	"strings"
)

type Campus struct {
	ID        int64   `json:"id"`
	Name      string  `json:"name"`
	City      string  `json:"city"`
	Latitude  float64 `json:"latitude"`
	Longitude float64 `json:"longitude"`
}

type PublicKos struct {
	ID               int64    `json:"id"`
	Name             string   `json:"name"`
	Slug             string   `json:"slug"`
	Description      *string  `json:"description"`
	Address          string   `json:"address"`
	City             string   `json:"city"`
	District         *string  `json:"district"`
	ContactPhone     *string  `json:"contact_phone"`
	GenderType       string   `json:"gender_type"`
	Latitude         *float64 `json:"latitude"`
	Longitude        *float64 `json:"longitude"`
	MinPrice         int64    `json:"min_price"`
	RoomCount        int64    `json:"room_count"`
	AvailableRooms   int64    `json:"available_rooms"`
	OccupiedRooms    int64    `json:"occupied_rooms"`
	Rating           float64  `json:"rating"`
	ReviewCount      int64    `json:"review_count"`
	DistanceKM       *float64 `json:"distance_km"`
	CampusDistanceKM *float64 `json:"campus_distance_km"`
	MinSize          float64  `json:"min_size"`
	Photos           []string `json:"photos"`
}

func (s *Store) ListCampuses(ctx context.Context) ([]Campus, error) {
	rows, err := s.DB.QueryContext(ctx,
		`SELECT id, name, city, latitude, longitude FROM campuses ORDER BY city, name`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []Campus{}
	for rows.Next() {
		var campus Campus
		if err := rows.Scan(&campus.ID, &campus.Name, &campus.City, &campus.Latitude, &campus.Longitude); err != nil {
			return nil, err
		}
		out = append(out, campus)
	}
	return out, rows.Err()
}

// Kolom + FROM yang dipakai bersama oleh daftar kos publik dan halaman detail.
const publicKosCols = `k.id, k.name, k.slug, k.description, k.address, k.city, k.district, k.contact_phone, k.gender_type,
	                 k.latitude, k.longitude, COALESCE(MIN(rt.price_monthly), 0),
	                 COUNT(DISTINCT r.id),
	                 COUNT(DISTINCT CASE WHEN r.status = 'available' THEN r.id END),
	                 COUNT(DISTINCT active_t.id),
	                 COALESCE(AVG(rv.rating), 0), COUNT(DISTINCT rv.id),
	                 COALESCE(MIN(rt.size_m2), 0)`

const publicKosFrom = `
	          FROM kos k
	          LEFT JOIN rooms r ON r.kos_id = k.id
	          LEFT JOIN tenancies active_t ON active_t.room_id = r.id AND active_t.kos_id = r.kos_id
	               AND active_t.status = 'active'
	          LEFT JOIN room_types rt ON rt.id = r.room_type_id AND rt.kos_id = r.kos_id
	          LEFT JOIN reviews rv ON rv.kos_id = k.id AND rv.is_visible = 1
	          WHERE k.status = 'verified' AND k.is_listed = 1`

func (s *Store) attachPhotos(ctx context.Context, list []PublicKos) error {
	ids := make([]int64, len(list))
	for i := range list {
		ids[i] = list[i].ID
	}
	photos, err := s.PhotosFor(ctx, ids)
	if err != nil {
		return err
	}
	for i := range list {
		list[i].Photos = photos[list[i].ID]
		if list[i].Photos == nil {
			list[i].Photos = []string{}
		}
	}
	return nil
}

type PublicRoomType struct {
	ID             int64    `json:"id"`
	Name           string   `json:"name"`
	PriceMonthly   int64    `json:"price_monthly"`
	SizeM2         *float64 `json:"size_m2"`
	Description    *string  `json:"description"`
	AvailableRooms int64    `json:"available_rooms"`
}

type PublicKosDetail struct {
	PublicKos
	Rules      *string          `json:"rules"`
	Facilities []string         `json:"facilities"`
	RoomTypes  []PublicRoomType `json:"room_types"`
}

// PublicKosBySlug = halaman detail kos yang bisa dilihat siapa pun (tanpa login).
func (s *Store) PublicKosBySlug(ctx context.Context, slug string) (PublicKosDetail, error) {
	var d PublicKosDetail
	var latDB, lngDB sql.NullFloat64
	var fac sql.NullString
	err := s.DB.QueryRowContext(ctx,
		`SELECT `+publicKosCols+`, k.rules, k.facilities`+publicKosFrom+` AND k.slug = ? GROUP BY k.id`, slug).
		Scan(&d.ID, &d.Name, &d.Slug, &d.Description, &d.Address, &d.City, &d.District,
			&d.ContactPhone, &d.GenderType, &latDB, &lngDB, &d.MinPrice, &d.RoomCount, &d.AvailableRooms,
			&d.OccupiedRooms, &d.Rating, &d.ReviewCount, &d.MinSize, &d.Rules, &fac)
	if errors.Is(err, sql.ErrNoRows) {
		return d, NotFound("kos tidak ditemukan")
	}
	if err != nil {
		return d, err
	}
	if latDB.Valid {
		d.Latitude = &latDB.Float64
	}
	if lngDB.Valid {
		d.Longitude = &lngDB.Float64
	}
	d.Facilities = decodeFacilities(fac)

	photos, err := s.PhotosFor(ctx, []int64{d.ID})
	if err != nil {
		return d, err
	}
	d.Photos = photos[d.ID]
	if d.Photos == nil {
		d.Photos = []string{}
	}

	rows, err := s.DB.QueryContext(ctx,
		`SELECT rt.id, rt.name, rt.price_monthly, rt.size_m2, rt.description,
		        (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id AND r.kos_id = rt.kos_id AND r.status = 'available')
		 FROM room_types rt WHERE rt.kos_id = ? ORDER BY rt.price_monthly, rt.name`, d.ID)
	if err != nil {
		return d, err
	}
	defer rows.Close()
	d.RoomTypes = []PublicRoomType{}
	for rows.Next() {
		var t PublicRoomType
		if err := rows.Scan(&t.ID, &t.Name, &t.PriceMonthly, &t.SizeM2, &t.Description, &t.AvailableRooms); err != nil {
			return d, err
		}
		d.RoomTypes = append(d.RoomTypes, t)
	}
	return d, rows.Err()
}

func (s *Store) PublicKos(ctx context.Context, search string, lat, lng *float64, campusID int64) ([]PublicKos, error) {
	return s.listPublicKos(ctx, search, lat, lng, campusID, false)
}

func (s *Store) FeaturedPublicKos(ctx context.Context, search string, campusID int64) ([]PublicKos, error) {
	return s.listPublicKos(ctx, search, nil, nil, campusID, true)
}

func (s *Store) listPublicKos(ctx context.Context, search string, lat, lng *float64, campusID int64, featuredOnly bool) ([]PublicKos, error) {
	var campus *Campus
	if campusID != 0 {
		var c Campus
		err := s.DB.QueryRowContext(ctx,
			`SELECT id, name, city, latitude, longitude FROM campuses WHERE id = ?`, campusID).
			Scan(&c.ID, &c.Name, &c.City, &c.Latitude, &c.Longitude)
		if errors.Is(err, sql.ErrNoRows) {
			return nil, NotFound("kampus tidak ditemukan")
		}
		if err != nil {
			return nil, err
		}
		campus = &c
	}

	query := `SELECT ` + publicKosCols + publicKosFrom
	args := []any{}
	if featuredOnly {
		query += ` AND EXISTS(
			SELECT 1 FROM kos_promotions p
			WHERE p.kos_id = k.id AND p.status = 'approved' AND p.expires_at > NOW()
		)`
	}
	search = strings.TrimSpace(search)
	if search != "" {
		pattern := "%" + search + "%"
		query += ` AND (k.name LIKE ? OR k.city LIKE ? OR k.district LIKE ? OR k.address LIKE ?)`
		args = append(args, pattern, pattern, pattern, pattern)
	}
	query += ` GROUP BY k.id ORDER BY k.id DESC`

	rows, err := s.DB.QueryContext(ctx, query, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []PublicKos{}
	for rows.Next() {
		var k PublicKos
		var latDB, lngDB sql.NullFloat64
		if err := rows.Scan(&k.ID, &k.Name, &k.Slug, &k.Description, &k.Address, &k.City, &k.District,
			&k.ContactPhone, &k.GenderType, &latDB, &lngDB, &k.MinPrice, &k.RoomCount, &k.AvailableRooms,
			&k.OccupiedRooms, &k.Rating, &k.ReviewCount, &k.MinSize); err != nil {
			return nil, err
		}
		if latDB.Valid {
			k.Latitude = &latDB.Float64
		}
		if lngDB.Valid {
			k.Longitude = &lngDB.Float64
		}
		if lat != nil && lng != nil && k.Latitude != nil && k.Longitude != nil {
			distance := distanceKM(*lat, *lng, *k.Latitude, *k.Longitude)
			k.DistanceKM = &distance
		}
		if campus != nil && k.Latitude != nil && k.Longitude != nil {
			distance := distanceKM(campus.Latitude, campus.Longitude, *k.Latitude, *k.Longitude)
			k.CampusDistanceKM = &distance
		}
		out = append(out, k)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	if err := s.attachPhotos(ctx, out); err != nil {
		return nil, err
	}
	sort.SliceStable(out, func(i, j int) bool {
		if lat != nil && lng != nil {
			if (out[i].DistanceKM == nil) != (out[j].DistanceKM == nil) {
				return out[i].DistanceKM != nil
			}
			if out[i].DistanceKM != nil && out[j].DistanceKM != nil && *out[i].DistanceKM != *out[j].DistanceKM {
				return *out[i].DistanceKM < *out[j].DistanceKM
			}
		}
		if campus != nil {
			if (out[i].CampusDistanceKM == nil) != (out[j].CampusDistanceKM == nil) {
				return out[i].CampusDistanceKM != nil
			}
			if out[i].CampusDistanceKM != nil && out[j].CampusDistanceKM != nil && *out[i].CampusDistanceKM != *out[j].CampusDistanceKM {
				return *out[i].CampusDistanceKM < *out[j].CampusDistanceKM
			}
		}
		if out[i].Rating != out[j].Rating {
			return out[i].Rating > out[j].Rating
		}
		return out[i].AvailableRooms > out[j].AvailableRooms
	})
	return out, nil
}

func distanceKM(lat1, lng1, lat2, lng2 float64) float64 {
	const earthRadiusKM = 6371.0088
	radians := func(degrees float64) float64 { return degrees * math.Pi / 180 }
	dLat := radians(lat2 - lat1)
	dLng := radians(lng2 - lng1)
	a := math.Sin(dLat/2)*math.Sin(dLat/2) +
		math.Cos(radians(lat1))*math.Cos(radians(lat2))*math.Sin(dLng/2)*math.Sin(dLng/2)
	if a > 1 {
		a = 1
	}
	return earthRadiusKM * 2 * math.Atan2(math.Sqrt(a), math.Sqrt(1-a))
}

func (s *Store) IsSuperAdmin(ctx context.Context, userID int64) (bool, error) {
	var allowed bool
	err := s.DB.QueryRowContext(ctx, `SELECT is_super_admin FROM users WHERE id = ?`, userID).Scan(&allowed)
	if errors.Is(err, sql.ErrNoRows) {
		return false, NotFound("pengguna tidak ditemukan")
	}
	return allowed, err
}
