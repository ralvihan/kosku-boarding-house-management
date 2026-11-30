package main

import (
	"context"
	"database/sql"
	"flag"
	"fmt"
	"log"
	"math/rand"
	"strings"
	"time"

	"kosku/internal/auth"
	"kosku/internal/config"
	"kosku/internal/db"
)

const (
	demoPassword = "Password123!"
	dtLayout     = "2006-01-02 15:04:05"
	dLayout      = "2006-01-02"
)

type kosSeed struct {
	name, city, district, address, gender, phone, desc string
	lat, lng                                            float64
	owner                                               int
	managers                                            []int
	base                                                int64
	floors, per                                         int
}

var kosData = []kosSeed{
	{"Kos Melati Residence", "Depok", "Beji", "Jl. Margonda Raya No. 112, Beji", "putri", "081211110001", "Kos putri nyaman 5 menit dari kampus UI, dekat stasiun dan pusat kuliner Margonda.", -6.3689, 106.8301, 0, []int{0}, 1300000, 3, 5},
	{"Kos Anggrek Putra", "Depok", "Pondok Cina", "Jl. Pondok Cina No. 8", "putra", "081211110002", "Kos putra bersih dengan parkir luas, jalan kaki ke kampus UI.", -6.3745, 106.8330, 0, []int{0}, 1150000, 3, 4},
	{"Griya Telkom Dayeuhkolot", "Bandung", "Dayeuhkolot", "Jl. Telekomunikasi No. 21, Dayeuhkolot", "campur", "081211110003", "Dekat Telkom University, wifi kencang, cocok untuk mahasiswa dan karyawan.", -6.9751, 107.6325, 1, []int{1}, 1000000, 3, 5},
	{"Kos Dago Asri", "Bandung", "Coblong", "Jl. Dago Atas No. 45, Coblong", "putri", "081211110004", "Udara sejuk Dago, 10 menit ke ITB, ada dapur bersama dan rooftop.", -6.8890, 107.6125, 1, []int{1}, 1450000, 2, 5},
	{"Kos Jatinangor Hijau", "Sumedang", "Jatinangor", "Jl. Raya Jatinangor No. 77", "putra", "081211110005", "Dekat Unpad dan IPDN, area tenang dengan banyak warung makan murah.", -6.9290, 107.7740, 1, []int{}, 900000, 3, 4},
	{"Kos Kaliurang Nyaman", "Sleman", "Depok", "Jl. Kaliurang Km 5 No. 14", "campur", "081211110006", "Lokasi strategis dekat UGM, kamar luas dengan kamar mandi dalam.", -7.7650, 110.3790, 2, []int{2}, 850000, 3, 5},
	{"Kos Keputih Asri", "Surabaya", "Sukolilo", "Jl. Keputih Tegal No. 30, Sukolilo", "putra", "081211110007", "Dekat ITS, kamar ber-AC, ada laundry kiloan dan parkir motor.", -7.2900, 112.7930, 2, []int{}, 950000, 3, 4},
	{"Kos Cipete Modern", "Jakarta Selatan", "Cilandak", "Jl. Cipete Raya No. 18", "campur", "081211110008", "Kos modern di Jakarta Selatan, dekat MRT, kafe, dan perkantoran.", -6.2750, 106.7970, 0, []int{2}, 2000000, 3, 4},
	{"Kos Tomang Mawar", "Jakarta Barat", "Grogol Petamburan", "Jl. Tomang Raya No. 52", "putri", "081211110009", "Kos putri aman dengan penjaga 24 jam, dekat Trisakti dan Untar.", -6.1740, 106.7920, 2, []int{}, 1500000, 3, 4},
}

var (
	femaleNames = []string{"Aisyah", "Nadia", "Putri", "Salsabila", "Anisa", "Dewi", "Rahma", "Citra", "Fitri", "Laras", "Maya", "Nabila", "Sekar", "Tiara", "Zahra", "Alya", "Bunga", "Intan", "Kirana", "Wulan"}
	maleNames   = []string{"Rizky", "Fajar", "Bagas", "Dimas", "Farhan", "Galih", "Hafiz", "Ilham", "Joko", "Kevin", "Naufal", "Rafi", "Satria", "Teguh", "Wahyu", "Yoga", "Arif", "Bayu", "Dani", "Eko"}
	lastNames   = []string{"Pratama", "Saputra", "Ramadhan", "Hidayat", "Nugroho", "Wibowo", "Lestari", "Kurniawan", "Permata", "Fauzi", "Maulana", "Utami", "Firmansyah", "Anggraini", "Setiawan", "Handayani"}

	reviewTexts = map[int][]string{
		5: {"Kosnya bersih banget, pengelolanya ramah dan responsif.", "Lokasi dekat kampus, fasilitas lengkap, betah banget!", "Worth it dengan harganya, wifi kencang."},
		4: {"Nyaman dan aman, cuma parkir agak sempit.", "Kamar bersih, air lancar, pengelola sigap kalau ada keluhan."},
		3: {"Lumayan untuk harga segini, cuma agak berisik kalau malam."},
	}
	announcements = [][2]string{
		{"Jadwal kebersihan area bersama", "Kebersihan area bersama dilakukan setiap Sabtu pagi. Mohon kamar tidak dikunci dari dalam saat petugas lewat."},
		{"Pembayaran sewa sebelum jatuh tempo", "Mohon lunasi sewa sebelum tanggal jatuh tempo ya. Bukti transfer bisa diunggah langsung lewat halaman Tagihan."},
		{"Perbaikan air dan listrik", "Akan ada pemeliharaan instalasi air dan listrik hari Rabu pukul 10.00-13.00. Mohon maaf atas ketidaknyamanannya."},
	}
	typeSeeds = []struct {
		name, desc string
		size       float64
		mult       float64
	}{
		{"Standar", "Kasur, lemari, meja belajar, kipas angin. Kamar mandi luar.", 9, 1},
		{"Deluxe", "AC, kasur, lemari, meja belajar. Kamar mandi dalam.", 12, 1.45},
		{"Premium", "AC, water heater, kasur queen, TV, kamar mandi dalam.", 16, 2.0},
	}
)

type unpaidInv struct{ invID, userID int64 }
type tenRef struct {
	id, userID int64
	lease      string
}

type seeder struct {
	ctx    context.Context
	tx     *sql.Tx
	rnd    *rand.Rand
	hash   string
	now    time.Time
	mon    time.Time
	resN   int
	unpaid []unpaidInv
	tens   []tenRef
}

func main() {
	reset := flag.Bool("reset", false, "hapus data demo lalu seed ulang")
	flag.Parse()

	cfg, err := config.LoadConfig()
	if err != nil {
		log.Fatal(err)
	}
	conn, err := db.OpenDB(cfg.DSN)
	if err != nil {
		log.Fatalf("gagal konek database: %v", err)
	}
	defer conn.Close()
	ctx := context.Background()

	if *reset {
		if err := resetDemo(ctx, conn); err != nil {
			log.Fatalf("reset gagal: %v", err)
		}
		log.Println("Data demo lama dihapus.")
	}

	var exists int
	_ = conn.QueryRowContext(ctx, `SELECT COUNT(*) FROM users WHERE email = 'admin@kosku.test'`).Scan(&exists)
	if exists > 0 {
		log.Println("Seed sudah pernah dijalankan. Pakai: go run ./cmd/seed -reset")
		return
	}

	hash, err := auth.HashPassword(demoPassword)
	if err != nil {
		log.Fatal(err)
	}
	now := time.Now()
	s := &seeder{
		ctx: ctx, rnd: rand.New(rand.NewSource(7)), hash: hash, now: now,
		mon: time.Date(now.Year(), now.Month(), 1, 0, 0, 0, 0, time.Local),
	}
	tx, err := conn.BeginTx(ctx, nil)
	if err != nil {
		log.Fatal(err)
	}
	defer tx.Rollback()
	s.tx = tx
	s.run()
	if err := tx.Commit(); err != nil {
		log.Fatal(err)
	}

	fmt.Println("\nSeed selesai. Semua akun memakai password:", demoPassword)
	fmt.Println(strings.Join([]string{
		"  admin@kosku.test       Super admin platform (setujui pengajuan kos, panel Admin)",
		"  owner1@kosku.test      Pemilik: Melati Residence, Anggrek Putra, Cipete Modern",
		"  owner2@kosku.test      Pemilik: Griya Telkom, Dago Asri, Jatinangor Hijau",
		"  owner3@kosku.test      Pemilik: Kaliurang Nyaman, Keputih Asri, Tomang Mawar",
		"  owner4@kosku.test      Calon pemilik: 2 kos masih menunggu persetujuan admin",
		"  manager1@kosku.test    Pengelola: Melati Residence, Anggrek Putra",
		"  manager2@kosku.test    Pengelola: Griya Telkom, Dago Asri",
		"  manager3@kosku.test    Pengelola: Kaliurang Nyaman, Cipete Modern",
		"  resident1@kosku.test   Penghuni (Melati Residence); resident2..N penghuni kos lain",
		"  pencari@kosku.test     Pengguna biasa tanpa kos (belum jadi member)",
	}, "\n"))
}

func resetDemo(ctx context.Context, conn *sql.DB) error {
	c, err := conn.Conn(ctx)
	if err != nil {
		return err
	}
	defer c.Close()
	if _, err := c.ExecContext(ctx, `SET FOREIGN_KEY_CHECKS = 0`); err != nil {
		return err
	}
	defer c.ExecContext(ctx, `SET FOREIGN_KEY_CHECKS = 1`)

	kosSub := `(SELECT id FROM kos WHERE slug LIKE '%-demo%')`
	userSub := `(SELECT id FROM users WHERE email LIKE '%@kosku.test')`
	stmts := []string{
		`DELETE FROM review_likes WHERE review_id IN (SELECT id FROM reviews WHERE kos_id IN ` + kosSub + `)`,
		`DELETE FROM review_likes WHERE user_id IN ` + userSub,
		`DELETE FROM reviews WHERE kos_id IN ` + kosSub,
		`DELETE FROM payments WHERE kos_id IN ` + kosSub,
		`DELETE FROM invoice_adjustments WHERE kos_id IN ` + kosSub,
		`DELETE FROM invoices WHERE kos_id IN ` + kosSub,
		`DELETE FROM tenancy_requests WHERE kos_id IN ` + kosSub,
		`DELETE FROM complaints WHERE kos_id IN ` + kosSub,
		`DELETE FROM rental_inquiries WHERE kos_id IN ` + kosSub,
		`DELETE FROM tenancies WHERE kos_id IN ` + kosSub,
		`DELETE FROM kos_photos WHERE kos_id IN ` + kosSub,
		`DELETE FROM rooms WHERE kos_id IN ` + kosSub,
		`DELETE FROM room_type_facilities WHERE room_type_id IN (SELECT id FROM room_types WHERE kos_id IN ` + kosSub + `)`,
		`DELETE FROM room_types WHERE kos_id IN ` + kosSub,
		`DELETE FROM kos_facilities WHERE kos_id IN ` + kosSub,
		`DELETE FROM kos_invites WHERE kos_id IN ` + kosSub,
		`DELETE FROM kos_members WHERE kos_id IN ` + kosSub,
		`DELETE FROM announcements WHERE kos_id IN ` + kosSub,
		`DELETE FROM kos_registration_requests WHERE kos_id IN ` + kosSub,
		`DELETE FROM chat_messages WHERE kos_id IN ` + kosSub,
		`DELETE FROM notifications WHERE kos_id IN ` + kosSub,
		`DELETE FROM notifications WHERE user_id IN ` + userSub,
		`DELETE FROM refresh_tokens WHERE user_id IN ` + userSub,
		`DELETE FROM kos WHERE slug LIKE '%-demo%'`,
		`DELETE FROM users WHERE email LIKE '%@kosku.test'`,
	}
	for _, q := range stmts {
		if _, err := c.ExecContext(ctx, q); err != nil {
			return fmt.Errorf("%w (query: %s)", err, q)
		}
	}
	return nil
}

func (s *seeder) exec(q string, args ...any) int64 {
	res, err := s.tx.ExecContext(s.ctx, q, args...)
	if err != nil {
		log.Fatalf("seed gagal: %v\nquery: %s", err, q)
	}
	id, _ := res.LastInsertId()
	return id
}

func (s *seeder) user(name, email string, admin bool) int64 {
	phone := fmt.Sprintf("08%d", 1000000000+s.rnd.Intn(899999999))
	return s.exec(`INSERT INTO users (name, email, phone, password_hash, is_super_admin) VALUES (?, ?, ?, ?, ?)`,
		name, email, phone, s.hash, admin)
}

func (s *seeder) person(gender string) string {
	pool := femaleNames
	if gender == "putra" || (gender == "campur" && s.rnd.Intn(2) == 0) {
		pool = maleNames
	}
	return pool[s.rnd.Intn(len(pool))] + " " + lastNames[s.rnd.Intn(len(lastNames))]
}

func (s *seeder) run() {
	s.user("Admin KosKu", "admin@kosku.test", true)
	owners := []int64{
		s.user("Budi Santoso", "owner1@kosku.test", false),
		s.user("Siti Rahayu", "owner2@kosku.test", false),
		s.user("Hendra Wijaya", "owner3@kosku.test", false),
		s.user("Dewi Lestari", "owner4@kosku.test", false),
	}
	managers := []int64{
		s.user("Rina Pratiwi", "manager1@kosku.test", false),
		s.user("Agus Setiawan", "manager2@kosku.test", false),
		s.user("Maya Kusuma", "manager3@kosku.test", false),
	}
	s.user("Calon Penghuni", "pencari@kosku.test", false)

	for i, k := range kosData {
		s.kos(i, k, owners, managers)
	}

	pending := []kosSeed{
		{name: "Kos Bintaro Sejuk", city: "Tangerang Selatan", district: "Pondok Aren", address: "Jl. Bintaro Utama Sektor 3 No. 9", gender: "campur", phone: "081211110010", desc: "Kos baru dekat stasiun Bintaro, siap dihuni bulan depan.", lat: -6.2740, lng: 106.7310},
		{name: "Kos Kelapa Gading Putri", city: "Jakarta Utara", district: "Kelapa Gading", address: "Jl. Boulevard Barat No. 5", gender: "putri", phone: "081211110011", desc: "Kos putri eksklusif dekat mall dan kampus.", lat: -6.1580, lng: 106.9050},
	}
	for i, k := range pending {
		kosID := s.exec(`INSERT INTO kos (name, slug, description, address, city, district, latitude, longitude, gender_type, rules, contact_phone, status, is_listed)
		                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0)`,
			k.name, slugify(k.name, 100+i), k.desc, k.address, k.city, k.district, k.lat, k.lng, k.gender, "Jam malam 23.00.", k.phone)
		s.exec(`INSERT INTO kos_registration_requests (kos_id, applicant_id) VALUES (?, ?)`, kosID, owners[3])
	}
}

func (s *seeder) kos(idx int, k kosSeed, owners, managers []int64) {
	ownerID := owners[k.owner]
	s.unpaid, s.tens = nil, nil
	kosID := s.exec(`INSERT INTO kos (name, slug, description, address, city, district, latitude, longitude, gender_type, rules, contact_phone, status, is_listed)
	                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'verified', 1)`,
		k.name, slugify(k.name, idx), k.desc, k.address, k.city, k.district, k.lat, k.lng, k.gender,
		"Jam malam 23.00. Tamu tidak boleh menginap. Dilarang merokok di dalam kamar. Jaga kebersihan area bersama.", k.phone)
	s.exec(`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'owner')`, kosID, ownerID)
	for _, m := range k.managers {
		s.exec(`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'manager')`, kosID, managers[m])
	}

	typeIDs := make([]int64, len(typeSeeds))
	prices := make([]int64, len(typeSeeds))
	for i, t := range typeSeeds {
		prices[i] = round50(float64(k.base) * t.mult)
		typeIDs[i] = s.exec(`INSERT INTO room_types (kos_id, name, price_monthly, size_m2, description) VALUES (?, ?, ?, ?, ?)`,
			kosID, t.name, prices[i], t.size, t.desc)
	}

	total, n, tenN := k.floors*k.per, 0, 0
	for f := 1; f <= k.floors; f++ {
		for i := 1; i <= k.per; i++ {
			n++
			ti := (f + i) % len(typeSeeds)
			roomID := s.exec(`INSERT INTO rooms (kos_id, room_type_id, number, floor) VALUES (?, ?, ?, ?)`,
				kosID, typeIDs[ti], fmt.Sprintf("%d%02d", f, i), f)
			switch {
			case n == total:
			case n == total-1:
				s.exec(`UPDATE rooms SET status = 'maintenance' WHERE id = ?`, roomID)
			case s.rnd.Float64() <= 0.78:
				tenN++
				s.tenancy(kosID, roomID, prices[ti], k.gender, ownerID, tenN)
			}
		}
	}

	for _, a := range announcements {
		s.exec(`INSERT INTO announcements (kos_id, author_id, title, body) VALUES (?, ?, ?, ?)`, kosID, ownerID, a[0], a[1])
	}

	if len(s.unpaid) > 0 {
		u := s.unpaid[0]
		if idx%2 == 0 {
			s.exec(`INSERT INTO invoice_adjustments (kos_id, invoice_id, type, amount, promised_date, reason, status, requested_by)
			        VALUES (?, ?, 'extend', 0, ?, ?, 'pending', ?)`,
				kosID, u.invID, s.now.AddDate(0, 0, 7).Format(dLayout), "Gaji belum cair, minta mundur seminggu.", u.userID)
		} else {
			s.exec(`INSERT INTO invoice_adjustments (kos_id, invoice_id, type, amount, promised_date, reason, status, requested_by)
			        VALUES (?, ?, 'reduce', 150000, NULL, ?, 'pending', ?)`,
				kosID, u.invID, "AC rusak dua minggu, mohon keringanan.", u.userID)
		}
	}
	var gotRenew, gotOut bool
	for _, t := range s.tens {
		switch {
		case t.lease == "fixed" && !gotRenew:
			gotRenew = true
			s.exec(`INSERT INTO tenancy_requests (kos_id, tenancy_id, type, requested_months, requested_end_date, requested_by)
			        VALUES (?, ?, 'renew', 6, NULL, ?)`, kosID, t.id, t.userID)
		case t.lease == "monthly" && !gotOut:
			gotOut = true
			s.exec(`INSERT INTO tenancy_requests (kos_id, tenancy_id, type, requested_months, requested_end_date, requested_by)
			        VALUES (?, ?, 'checkout', NULL, ?, ?)`, kosID, t.id, s.now.AddDate(0, 0, 20).Format(dLayout), t.userID)
		}
	}
}

func (s *seeder) tenancy(kosID, roomID, price int64, gender string, staff int64, n int) {
	s.resN++
	userID := s.user(s.person(gender), fmt.Sprintf("resident%d@kosku.test", s.resN), false)
	s.exec(`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'resident')`, kosID, userID)

	lease, months := "monthly", 0
	var start time.Time
	switch {
	case n%5 == 0:
		lease, months = "fixed", 6
		end := s.now.AddDate(0, 0, 12+s.rnd.Intn(10))
		start = end.AddDate(0, -6, 0)
	case n%4 == 1:
		lease, months = "fixed", 12
		start = s.randStart()
	default:
		start = s.randStart()
	}
	var endDate any
	if lease == "fixed" {
		endDate = start.AddDate(0, months, 0).Format(dLayout)
	}
	dueDay := []int{1, 5, 10, 15, 20, 25}[s.rnd.Intn(6)]
	var deposit int64
	depositStatus := "none"
	if s.rnd.Intn(2) == 0 {
		deposit, depositStatus = price, "held"
	}
	tenID := s.exec(`INSERT INTO tenancies (kos_id, room_id, user_id, start_date, end_date, lease_type, due_day, monthly_price, deposit_amount, deposit_status, status)
	                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')`,
		kosID, roomID, userID, start.Format(dLayout), endDate, lease, dueDay, price, deposit, depositStatus)
	s.exec(`UPDATE rooms SET status = 'occupied' WHERE id = ?`, roomID)
	s.tens = append(s.tens, tenRef{tenID, userID, lease})

	first := time.Date(start.Year(), start.Month(), 1, 0, 0, 0, 0, time.Local)
	p := first
	if low := s.mon.AddDate(0, -5, 0); p.Before(low) {
		p = low
	}
	for ; !p.After(s.mon); p = p.AddDate(0, 1, 0) {
		due := time.Date(p.Year(), p.Month(), dueDay, 0, 0, 0, 0, time.Local)
		if p.Equal(first) {
			due = start
		}
		s.invoice(kosID, tenID, userID, staff, p, due, price)
	}

	if s.rnd.Float64() < 0.5 {
		rating := 5 - s.rnd.Intn(3)
		texts := reviewTexts[rating]
		s.exec(`INSERT INTO reviews (kos_id, tenancy_id, rating, comment, is_visible) VALUES (?, ?, ?, ?, 1)`,
			kosID, tenID, rating, texts[s.rnd.Intn(len(texts))])
	}
}

func (s *seeder) randStart() time.Time {
	base := s.mon.AddDate(0, -(1 + s.rnd.Intn(8)), 0)
	return time.Date(base.Year(), base.Month(), 1+s.rnd.Intn(27), 0, 0, 0, 0, time.Local)
}

func (s *seeder) invoice(kosID, tenID, userID, staff int64, period, due time.Time, price int64) {
	cur := period.Equal(s.mon)
	r := s.rnd.Float64()
	status := "paid"
	switch {
	case !cur:
		if period.Equal(s.mon.AddDate(0, -1, 0)) && r < 0.12 {
			status = "unpaid"
		}
	case due.After(s.now):
		if r >= 0.25 {
			status = "unpaid"
		}
	case r < 0.45:
	case r < 0.65:
		status = "pending_verification"
	case r < 0.78:
		status = "partial"
	default:
		status = "unpaid"
	}

	payAt := due.AddDate(0, 0, s.rnd.Intn(5)).Add(10 * time.Hour)
	if payAt.After(s.now) {
		payAt = s.now.Add(-2 * time.Hour)
	}
	var paidAt any
	if status == "paid" {
		paidAt = payAt.Format(dtLayout)
	}
	invID := s.exec(`INSERT INTO invoices (kos_id, tenancy_id, period, amount, due_date, status, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?)`,
		kosID, tenID, period.Format(dLayout), price, due.Format(dLayout), status, paidAt)

	switch status {
	case "paid", "partial":
		amount := price
		if status == "partial" {
			amount = price / 2
		}
		method := "transfer"
		var proof any = "seed-bukti.png"
		if s.rnd.Intn(4) == 0 {
			method, proof = "cash", nil
		}
		s.exec(`INSERT INTO payments (kos_id, invoice_id, amount, method, proof_url, status, confirmed_by, confirmed_at)
		        VALUES (?, ?, ?, ?, ?, 'confirmed', ?, ?)`, kosID, invID, amount, method, proof, staff, payAt.Format(dtLayout))
	case "pending_verification":
		s.exec(`INSERT INTO payments (kos_id, invoice_id, amount, method, proof_url, status)
		        VALUES (?, ?, ?, 'transfer', 'seed-bukti.png', 'pending')`, kosID, invID, price)
	}
	if status == "unpaid" {
		s.unpaid = append(s.unpaid, unpaidInv{invID, userID})
	}
}

func slugify(name string, i int) string {
	return fmt.Sprintf("%s-demo%d", strings.ToLower(strings.ReplaceAll(strings.TrimSpace(name), " ", "-")), i+1)
}

func round50(v float64) int64 { return int64(v/50000+0.5) * 50000 }