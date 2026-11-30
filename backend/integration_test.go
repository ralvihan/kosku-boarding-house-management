package main

// Tes integrasi: butuh MySQL/MariaDB yang schema-nya sudah di-import.
//
//	TEST_DSN='root:@tcp(127.0.0.1:3306)/kos_platform_test?charset=utf8mb4&loc=Local' go test ./internal/api -v
//
// Pakai database terpisah (kos_platform_test), JANGAN database utama: tes ini menulis data.

import (
	"bytes"
	"database/sql"
	"encoding/json"
	"fmt"
	"io"
	"mime/multipart"
	"net/http"
	"net/http/httptest"
	"os"
	"strings"
	"testing"
	"time"

	"github.com/gin-gonic/gin"
	"kosku/internal/config"
	"kosku/internal/db"
	"kosku/internal/handler"
	"kosku/internal/store"
)

type env struct {
	t          *testing.T
	r          *gin.Engine
	conn       *sql.DB
	n          int
	adminToken string
}

func newEnv(t *testing.T) *env {
	dsn := os.Getenv("TEST_DSN")
	if dsn == "" {
		t.Skip("TEST_DSN tidak diset, tes integrasi dilewati")
	}
	conn, err := db.OpenDB(dsn)
	if err != nil {
		t.Fatalf("konek DB: %v", err)
	}
	t.Cleanup(func() { conn.Close() })
	gin.SetMode(gin.TestMode)
	cfg := &config.Config{
		JWTSecret:  strings.Repeat("x", 40),
		AccessTTL:  15 * time.Minute,
		RefreshTTL: 24 * time.Hour,
		UploadDir:  t.TempDir(),
	}
	e := &env{t: t, r: handler.NewRouter(cfg, store.NewStore(conn), nil), conn: conn}
	adminToken, email := e.register("platformAdmin")
	e.adminToken = adminToken
	if _, err := conn.Exec(`UPDATE users SET is_super_admin = 1 WHERE email = ?`, email); err != nil {
		t.Fatalf("siapkan admin platform: %v", err)
	}
	return e
}

func (e *env) do(method, path, token string, body any) (int, map[string]any) {
	var rd io.Reader
	if body != nil {
		b, _ := json.Marshal(body)
		rd = bytes.NewReader(b)
	}
	req := httptest.NewRequest(method, path, rd)
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	if token != "" {
		req.Header.Set("Authorization", "Bearer "+token)
	}
	w := httptest.NewRecorder()
	e.r.ServeHTTP(w, req)
	var out map[string]any
	_ = json.Unmarshal(w.Body.Bytes(), &out)
	return w.Code, out
}

func (e *env) upload(path, token string, amount int64, content []byte) (int, map[string]any) {
	var buf bytes.Buffer
	mw := multipart.NewWriter(&buf)
	_ = mw.WriteField("amount", fmt.Sprint(amount))
	fw, _ := mw.CreateFormFile("proof", "bukti.png")
	_, _ = fw.Write(content)
	_ = mw.Close()
	req := httptest.NewRequest("POST", path, &buf)
	req.Header.Set("Content-Type", mw.FormDataContentType())
	req.Header.Set("Authorization", "Bearer "+token)
	w := httptest.NewRecorder()
	e.r.ServeHTTP(w, req)
	var out map[string]any
	_ = json.Unmarshal(w.Body.Bytes(), &out)
	return w.Code, out
}

func (e *env) want(got, want int, body map[string]any) {
	e.t.Helper()
	if got != want {
		e.t.Fatalf("status = %d, mau %d, body: %v", got, want, body)
	}
}

func (e *env) register(name string) (token, email string) {
	e.t.Helper()
	e.n++
	email = fmt.Sprintf("%s.%d.%d@test.local", name, time.Now().UnixNano(), e.n)
	code, m := e.do("POST", "/api/auth/register", "", map[string]any{
		"name": name, "email": email, "password": "password123",
	})
	e.want(code, 201, m)
	tok := m["data"].(map[string]any)["tokens"].(map[string]any)["access_token"].(string)
	return tok, email
}

func idOf(m map[string]any) int64 { return int64(m["data"].(map[string]any)["id"].(float64)) }

func list(m map[string]any) []any { return m["data"].([]any) }

func (e *env) newKos(token, name string) int64 {
	e.t.Helper()
	kosID := e.newKosPending(token, name)
	requestID := e.pendingRequestID(kosID)
	code, m := e.do("POST", fmt.Sprintf("/api/admin/kos-requests/%d/decide", requestID), e.adminToken,
		map[string]any{"approve": true})
	e.want(code, 204, m)
	return kosID
}

func (e *env) newKosPending(token, name string) int64 {
	e.t.Helper()
	code, m := e.do("POST", "/api/kos", token, map[string]any{
		"name": name, "address": "Jl. Contoh 1", "city": "Jakarta",
	})
	e.want(code, 201, m)
	return idOf(m)
}

func (e *env) pendingRequestID(kosID int64) int64 {
	e.t.Helper()
	code, m := e.do("GET", "/api/admin/kos-requests", e.adminToken, nil)
	e.want(code, 200, m)
	var requestID int64
	for _, item := range list(m) {
		request := item.(map[string]any)
		if int64(request["kos_id"].(float64)) == kosID {
			requestID = int64(request["id"].(float64))
			break
		}
	}
	if requestID == 0 {
		e.t.Fatalf("pengajuan kos %d tidak ditemukan pada admin", kosID)
	}
	return requestID
}

func (e *env) newRoom(token string, kos int64, number string, price int64) int64 {
	e.t.Helper()
	code, m := e.do("POST", fmt.Sprintf("/api/kos/%d/room-types", kos), token,
		map[string]any{"name": "Standar " + number, "price_monthly": price})
	e.want(code, 201, m)
	typeID := idOf(m)
	code, m = e.do("POST", fmt.Sprintf("/api/kos/%d/rooms", kos), token,
		map[string]any{"room_type_id": typeID, "number": number, "floor": 1})
	e.want(code, 201, m)
	return idOf(m)
}

var tinyPNG = append([]byte("\x89PNG\r\n\x1a\n"), make([]byte, 64)...)

// ---------------------------------------------------------------------------
// Isolasi antar kos: bug paling fatal di aplikasi multi-tenant.
// ---------------------------------------------------------------------------
func TestTenantIsolation(t *testing.T) {
	e := newEnv(t)
	tokA, _ := e.register("ownerA")
	tokB, _ := e.register("ownerB")
	kosA := e.newKos(tokA, "Kos A")
	kosB := e.newKos(tokB, "Kos B")
	roomA := e.newRoom(tokA, kosA, "A1", 1000000)
	e.newRoom(tokB, kosB, "B1", 1000000)

	// owner B tidak boleh menyentuh apa pun di kos A
	for _, tc := range []struct{ method, path string }{
		{"GET", fmt.Sprintf("/api/kos/%d", kosA)},
		{"GET", fmt.Sprintf("/api/kos/%d/rooms", kosA)},
		{"GET", fmt.Sprintf("/api/kos/%d/invoices", kosA)},
		{"GET", fmt.Sprintf("/api/kos/%d/tenancies", kosA)},
		{"GET", fmt.Sprintf("/api/kos/%d/payments", kosA)},
		{"POST", fmt.Sprintf("/api/kos/%d/room-types", kosA)},
		{"POST", fmt.Sprintf("/api/kos/%d/billing/generate", kosA)},
	} {
		code, m := e.do(tc.method, tc.path, tokB, map[string]any{})
		if code != 403 {
			t.Errorf("%s %s sebagai owner kos lain = %d, harusnya 403 (%v)", tc.method, tc.path, code, m)
		}
	}

	// penghuni kos A: boleh urusan sendiri, tidak boleh endpoint pengelola, tidak boleh kos B
	tokR, emailR := e.register("residentA")
	code, m := e.do("POST", fmt.Sprintf("/api/kos/%d/tenancies", kosA), tokA, map[string]any{
		"room_id": roomA, "resident_email": emailR, "start_date": time.Now().Format("2006-01-02"),
		"lease_type": "monthly", "due_day": 5,
	})
	e.want(code, 201, m)

	if code, m := e.do("GET", fmt.Sprintf("/api/kos/%d/my/invoices", kosA), tokR, nil); code != 200 {
		t.Fatalf("penghuni lihat tagihan sendiri = %d (%v)", code, m)
	}
	for _, path := range []string{
		fmt.Sprintf("/api/kos/%d/invoices", kosA),
		fmt.Sprintf("/api/kos/%d/rooms", kosA),
		fmt.Sprintf("/api/kos/%d/payments", kosA),
		fmt.Sprintf("/api/kos/%d/tenancies", kosA),
		fmt.Sprintf("/api/kos/%d/members", kosA),
		fmt.Sprintf("/api/kos/%d/summary", kosA),
		fmt.Sprintf("/api/kos/%d/rooms", kosB),
		fmt.Sprintf("/api/kos/%d/my/invoices", kosB),
	} {
		if code, m := e.do("GET", path, tokR, nil); code != 403 {
			t.Errorf("GET %s sebagai penghuni = %d, harusnya 403 (%v)", path, code, m)
		}
	}

	// tanpa token = 401
	if code, _ := e.do("GET", fmt.Sprintf("/api/kos/%d", kosA), "", nil); code != 401 {
		t.Errorf("tanpa token = %d, harusnya 401", code)
	}

	// penghuni hanya melihat nama tersensor; pemilik tetap melihat nama penuh ketika disembunyikan
	code, directory := e.do("GET", fmt.Sprintf("/api/kos/%d/residents", kosA), tokR, nil)
	e.want(code, 200, directory)
	residents := list(directory)
	if len(residents) != 1 || !strings.Contains(residents[0].(map[string]any)["name"].(string), "*") {
		t.Fatalf("direktori penghuni harus menyensor nama: %v", directory)
	}
	code, directory = e.do("GET", fmt.Sprintf("/api/kos/%d/residents", kosA), tokA, nil)
	e.want(code, 200, directory)
	if list(directory)[0].(map[string]any)["name"] != "residentA" {
		t.Fatalf("pemilik harus melihat nama penuh: %v", directory)
	}
	if code, _ := e.do("PATCH", fmt.Sprintf("/api/kos/%d/my/directory-visibility", kosA), tokR, map[string]any{"hidden": true}); code != 204 {
		t.Fatalf("penghuni mengatur privasi = %d", code)
	}
	code, directory = e.do("GET", fmt.Sprintf("/api/kos/%d/residents", kosA), tokR, nil)
	e.want(code, 200, directory)
	if len(list(directory)) != 0 {
		t.Fatalf("nama tersembunyi tidak boleh terlihat penghuni lain: %v", directory)
	}
	code, directory = e.do("GET", fmt.Sprintf("/api/kos/%d/residents", kosA), tokA, nil)
	e.want(code, 200, directory)
	if len(list(directory)) != 1 || list(directory)[0].(map[string]any)["name"] != "residentA" {
		t.Fatalf("pemilik tetap harus melihat nama penuh yang disembunyikan: %v", directory)
	}
	if code, _ := e.do("PATCH", fmt.Sprintf("/api/kos/%d/my/directory-visibility", kosA), tokR, map[string]any{"hidden": true}); code != 204 {
		t.Fatalf("pengaturan privasi idempoten harus berhasil, dapat %d", code)
	}

	// lapis kedua: FK komposit di database menolak data silang kos meski kode Go-nya salah
	var userID int64
	if err := e.conn.QueryRow(`SELECT user_id FROM kos_members WHERE kos_id = ? AND role = 'resident' LIMIT 1`, kosA).Scan(&userID); err != nil {
		t.Fatal(err)
	}
	_, err := e.conn.Exec(
		`INSERT INTO tenancies (kos_id, room_id, user_id, start_date, due_day, monthly_price)
		 VALUES (?, ?, ?, CURDATE(), 1, 1000000)`, kosB, roomA, userID)
	if err == nil {
		t.Fatal("FK komposit gagal: tenancy kos B bisa memakai kamar kos A")
	}
}

func TestKosRegistrationRequiresPlatformApproval(t *testing.T) {
	e := newEnv(t)
	applicant, _ := e.register("applicant")
	kosID := e.newKosPending(applicant, "Kos Menunggu")
	code, ownKos := e.do("GET", "/api/me/kos", applicant, nil)
	e.want(code, 200, ownKos)
	if len(list(ownKos)) != 0 {
		t.Fatalf("pemohon belum boleh menjadi owner sebelum disetujui: %v", ownKos)
	}
	code, applications := e.do("GET", "/api/me/kos/requests", applicant, nil)
	e.want(code, 200, applications)
	if len(list(applications)) == 0 || list(applications)[0].(map[string]any)["status"] != "pending" {
		t.Fatalf("status pengajuan harus pending: %v", applications)
	}
	if code, _ := e.do("GET", fmt.Sprintf("/api/kos/%d", kosID), applicant, nil); code != 403 {
		t.Fatalf("pemohon belum boleh membuka pengelolaan kos, dapat %d", code)
	}
	if code, _ := e.do("GET", "/api/admin/kos-requests", applicant, nil); code != 403 {
		t.Fatalf("pemilik kos bukan otomatis admin platform, dapat %d", code)
	}
	if code, _ := e.do("GET", fmt.Sprintf("/api/kos/%d", kosID), e.adminToken, nil); code != 403 {
		t.Fatalf("admin platform bukan otomatis anggota kos, dapat %d", code)
	}
	requestID := e.pendingRequestID(kosID)
	code, result := e.do("POST", fmt.Sprintf("/api/admin/kos-requests/%d/decide", requestID), e.adminToken,
		map[string]any{"approve": true})
	e.want(code, 204, result)
	code, ownKos = e.do("GET", "/api/me/kos", applicant, nil)
	e.want(code, 200, ownKos)
	if len(list(ownKos)) != 1 || list(ownKos)[0].(map[string]any)["role"] != "owner" {
		t.Fatalf("setelah disetujui pemohon harus mendapat role owner: %v", ownKos)
	}
	if code, _ := e.do("POST", fmt.Sprintf("/api/admin/kos-requests/%d/decide", requestID), e.adminToken,
		map[string]any{"approve": true}); code != 409 {
		t.Fatalf("pengajuan yang diputuskan tidak boleh diulang, dapat %d", code)
	}
}

func TestPublicKosRecommendationsUseBothOrigins(t *testing.T) {
	e := newEnv(t)
	owner, _ := e.register("publicOwner")
	kosCode, kosResponse := e.do("POST", "/api/kos", owner, map[string]any{
		"name": "Kos Rekomendasi", "address": "Jl. Kampus 1", "city": "Bandung",
		"latitude": 0.0, "longitude": 0.0,
	})
	e.want(kosCode, 201, kosResponse)
	kosID := idOf(kosResponse)
	requestID := e.pendingRequestID(kosID)
	approveCode, approveResponse := e.do("POST", fmt.Sprintf("/api/admin/kos-requests/%d/decide", requestID), e.adminToken,
		map[string]any{"approve": true})
	e.want(approveCode, 204, approveResponse)
	e.newRoom(owner, kosID, "P1", 1250000)

	campusName := fmt.Sprintf("CampusTest%d", time.Now().UnixNano())
	campusResult, err := e.conn.Exec(
		`INSERT INTO campuses (name, city, latitude, longitude) VALUES (?, ?, ?, ?)`,
		campusName, "Bandung", 0.0, 0.1)
	if err != nil {
		t.Fatal(err)
	}
	campusID, err := campusResult.LastInsertId()
	if err != nil {
		t.Fatal(err)
	}
	code, result := e.do("GET",
		fmt.Sprintf("/api/public/kos?lat=0.1&lng=0.2&campus_id=%d", campusID), "", nil)
	e.want(code, 200, result)
	publicKos := list(result)
	var k map[string]any
	for _, item := range publicKos {
		candidate := item.(map[string]any)
		if int64(candidate["id"].(float64)) == kosID {
			k = candidate
			break
		}
	}
	if k == nil {
		t.Fatalf("kos terverifikasi harus tampil tanpa login: %v", result)
	}
	userDistance := k["distance_km"].(float64)
	campusDistance := k["campus_distance_km"].(float64)
	if !(campusDistance < userDistance) {
		t.Fatalf("jarak harus dihitung terpisah dari lokasi penghuni dan kampus: %v", k)
	}
	if k["available_rooms"].(float64) != 1 {
		t.Fatalf("jumlah kamar kosong harus tampil sebagai ringkasan publik: %v", k)
	}
	if k["occupied_rooms"].(float64) != 0 {
		t.Fatalf("endpoint publik hanya boleh mengembalikan jumlah kamar terisi: %v", k)
	}
	if strings.Contains(fmt.Sprint(k), "resident") || strings.Contains(fmt.Sprint(k), "email") {
		t.Fatalf("data penghuni/email tidak boleh muncul di endpoint publik: %v", k)
	}
}

// ---------------------------------------------------------------------------
// Alur utama: masuk -> tagihan -> bayar parsial -> keringanan -> lunas -> perpanjang -> keluar
// ---------------------------------------------------------------------------
func TestMainFlow(t *testing.T) {
	e := newEnv(t)
	owner, ownerEmail := e.register("owner")
	resident, residentEmail := e.register("penghuni")
	kos := e.newKos(owner, "Kos Flow")
	room := e.newRoom(owner, kos, "101", 1500000)
	base := fmt.Sprintf("/api/kos/%d", kos)
	todayStr := time.Now().Format("2006-01-02")

	// 1. penghuni masuk (kontrak 3 bulan) -> tagihan pertama otomatis
	code, m := e.do("POST", base+"/tenancies", owner, map[string]any{
		"room_id": room, "resident_email": residentEmail, "start_date": todayStr,
		"lease_type": "fixed", "months": 3, "due_day": 5, "deposit_amount": 1000000,
	})
	e.want(code, 201, m)
	tenancyID := idOf(m)

	// kamar yang sama tidak boleh dipakai dua penghuni aktif
	_, email2 := e.register("penghuni2")
	if code, _ := e.do("POST", base+"/tenancies", owner, map[string]any{
		"room_id": room, "resident_email": email2, "start_date": todayStr,
		"lease_type": "monthly", "due_day": 5,
	}); code != 409 {
		t.Fatalf("kamar terisi harusnya 409, dapat %d", code)
	}

	code, m = e.do("GET", base+"/my/invoices", resident, nil)
	e.want(code, 200, m)
	inv := list(m)
	if len(inv) != 1 {
		t.Fatalf("tagihan pertama harusnya 1, dapat %d", len(inv))
	}
	invoiceID := int64(inv[0].(map[string]any)["id"].(float64))
	invPath := fmt.Sprintf("%s/invoices/%d", base, invoiceID)
	myPay := fmt.Sprintf("%s/my/invoices/%d/pay", base, invoiceID)

	status := func() (string, float64) {
		code, m := e.do("GET", base+"/invoices", owner, nil)
		e.want(code, 200, m)
		for _, it := range list(m) {
			row := it.(map[string]any)
			if int64(row["id"].(float64)) == invoiceID {
				return row["status"].(string), row["remaining"].(float64)
			}
		}
		t.Fatal("tagihan tidak ada di daftar")
		return "", 0
	}

	// 2. file bukan gambar ditolak; nominal berlebih ditolak
	if code, _ := e.upload(myPay, resident, 500000, []byte("ini bukan gambar")); code != 400 {
		t.Fatalf("file non-gambar harusnya 400, dapat %d", code)
	}
	if code, _ := e.upload(myPay, resident, 9999999, tinyPNG); code != 400 {
		t.Fatalf("nominal melebihi sisa harusnya 400, dapat %d", code)
	}

	// 3. bayar parsial 500rb -> pending_verification -> dikonfirmasi -> partial
	code, m = e.upload(myPay, resident, 500000, tinyPNG)
	e.want(code, 201, m)
	paymentID := idOf(m)
	if s, _ := status(); s != "pending_verification" {
		t.Fatalf("status = %s, mau pending_verification", s)
	}
	if code, m := e.do("GET", fmt.Sprintf("%s/payments/%d/proof", base, paymentID), resident, nil); code != 200 {
		t.Fatalf("penghuni lihat bukti sendiri = %d (%v)", code, m)
	}
	code, m = e.do("POST", fmt.Sprintf("%s/payments/%d/confirm", base, paymentID), owner, map[string]any{})
	e.want(code, 204, m)
	if s, rem := status(); s != "partial" || rem != 1000000 {
		t.Fatalf("setelah konfirmasi: status=%s sisa=%v, mau partial & 1000000", s, rem)
	}
	// konfirmasi dua kali ditolak
	if code, _ := e.do("POST", fmt.Sprintf("%s/payments/%d/confirm", base, paymentID), owner, map[string]any{}); code != 409 {
		t.Fatalf("konfirmasi ganda harusnya 409, dapat %d", code)
	}

	// 4. keringanan: owner kurangi 200rb (langsung disetujui), pengelola dibatasi
	code, m = e.do("POST", invPath+"/adjust", owner, map[string]any{"type": "reduce", "amount": 200000, "reason": "diskon"})
	e.want(code, 200, m)
	if s, rem := status(); s != "partial" || rem != 800000 {
		t.Fatalf("setelah diskon: status=%s sisa=%v, mau partial & 800000", s, rem)
	}
	// alasan wajib
	if code, _ := e.do("POST", invPath+"/adjust", owner, map[string]any{"type": "reduce", "amount": 1000, "reason": ""}); code != 400 {
		t.Fatalf("tanpa alasan harusnya 400, dapat %d", code)
	}

	// 5. pengelola: 'tunda' <=14 hari langsung jalan, 'kurangi' jadi pengajuan, owner yang putuskan
	managerTok, _ := e.register("pengelola")
	code, m = e.do("POST", base+"/invites", owner, map[string]any{})
	e.want(code, 201, m)
	inviteCode := m["data"].(map[string]any)["code"].(string)
	code, m = e.do("POST", "/api/invites/accept", managerTok, map[string]any{"code": inviteCode})
	e.want(code, 201, m)

	inTen := time.Now().AddDate(0, 0, 10).Format("2006-01-02")
	code, m = e.do("POST", invPath+"/adjust", managerTok, map[string]any{"type": "extend", "promised_date": inTen, "reason": "gajian tgl segitu"})
	e.want(code, 200, m)
	if m["data"].(map[string]any)["status"] != "approved" {
		t.Fatalf("tunda 10 hari oleh pengelola harusnya langsung approved: %v", m)
	}
	code, m = e.do("POST", invPath+"/adjust", managerTok, map[string]any{"type": "reduce", "amount": 100000, "reason": "minta keringanan"})
	e.want(code, 200, m)
	if m["data"].(map[string]any)["status"] != "pending" {
		t.Fatalf("kurangi oleh pengelola harusnya pending: %v", m)
	}
	if code, _ := e.do("GET", base+"/invoices", managerTok, nil); code != 200 {
		t.Fatalf("pengelola lihat tagihan = %d", code)
	}
	if code, _ := e.do("GET", base+"/members", managerTok, nil); code != 403 {
		t.Fatalf("pengelola tidak boleh lihat daftar anggota, dapat %d", code)
	}
	code, m = e.do("GET", base+"/adjustments?status=pending", owner, nil)
	e.want(code, 200, m)
	pend := list(m)
	if len(pend) != 1 {
		t.Fatalf("pengajuan pending harusnya 1, dapat %d", len(pend))
	}
	adjID := int64(pend[0].(map[string]any)["id"].(float64))
	if code, _ := e.do("POST", fmt.Sprintf("%s/adjustments/%d/decide", base, adjID), managerTok, map[string]any{"approve": true}); code != 403 {
		t.Fatalf("pengelola tidak boleh memutuskan, dapat %d", code)
	}
	code, m = e.do("POST", fmt.Sprintf("%s/adjustments/%d/decide", base, adjID), owner, map[string]any{"approve": true})
	e.want(code, 204, m)
	if _, rem := status(); rem != 700000 {
		t.Fatalf("sisa setelah pengajuan disetujui = %v, mau 700000", rem)
	}

	// 6. bayar tunai sisa -> lunas
	code, m = e.do("POST", invPath+"/cash", managerTok, map[string]any{"amount": 700000, "note": "tunai"})
	e.want(code, 201, m)
	if s, rem := status(); s != "paid" || rem != 0 {
		t.Fatalf("akhir: status=%s sisa=%v, mau paid & 0", s, rem)
	}
	if code, _ := e.do("POST", invPath+"/cash", managerTok, map[string]any{"amount": 1000}); code != 409 {
		t.Fatalf("bayar tagihan lunas harusnya 409, dapat %d", code)
	}

	// 7. tagihan bulan depan dibuat sekali saja (idempotent)
	next := time.Now().AddDate(0, 1, 0).Format("2006-01")
	code, m = e.do("POST", base+"/billing/generate", owner, map[string]any{"period": next})
	e.want(code, 200, m)
	if c := m["data"].(map[string]any)["created"].(float64); c != 1 {
		t.Fatalf("generate pertama: created=%v, mau 1", c)
	}
	code, m = e.do("POST", base+"/billing/generate", owner, map[string]any{"period": next})
	e.want(code, 200, m)
	if c := m["data"].(map[string]any)["created"].(float64); c != 0 {
		t.Fatalf("generate kedua: created=%v, mau 0 (tidak boleh dobel)", c)
	}

	// 8. perpanjang: penghuni ajukan, owner setujui dengan harga baru
	code, m = e.do("POST", base+"/my/requests", resident, map[string]any{"type": "renew", "months": 2})
	e.want(code, 201, m)
	reqID := idOf(m)
	if code, _ := e.do("POST", base+"/my/requests", resident, map[string]any{"type": "renew", "months": 2}); code != 409 {
		t.Fatalf("pengajuan ganda harusnya 409, dapat %d", code)
	}
	endBefore := tenancyEnd(e, base, owner, tenancyID)
	code, m = e.do("POST", fmt.Sprintf("%s/requests/%d/decide", base, reqID), owner,
		map[string]any{"approve": true, "proposed_price": 1600000})
	e.want(code, 204, m)
	endAfter := tenancyEnd(e, base, owner, tenancyID)
	if !(endAfter > endBefore) {
		t.Fatalf("end_date harusnya bergeser: sebelum=%s sesudah=%s", endBefore, endAfter)
	}

	// 9. keluar: deposit wajib diputuskan; tagihan bulan depan yang belum disentuh dibatalkan
	if code, _ := e.do("POST", fmt.Sprintf("%s/tenancies/%d/end", base, tenancyID), owner, map[string]any{}); code != 400 {
		t.Fatalf("tanpa keputusan deposit harusnya 400, dapat %d", code)
	}
	code, m = e.do("POST", fmt.Sprintf("%s/tenancies/%d/end", base, tenancyID), owner, map[string]any{"deposit_status": "refunded"})
	e.want(code, 200, m)
	if o := m["data"].(map[string]any)["outstanding_invoices"].(float64); o != 0 {
		t.Fatalf("outstanding = %v, mau 0 (bulan depan dibatalkan, bulan ini lunas)", o)
	}
	if revoked := m["data"].(map[string]any)["access_revoked"]; revoked != true {
		t.Fatalf("akses penghuni harus dicabut setelah sewa terakhir berakhir: %v", m)
	}
	if code, _ := e.do("GET", base, resident, nil); code != 403 {
		t.Fatalf("penghuni yang sudah keluar harus kehilangan akses kos, dapat %d", code)
	}
	code, m = e.do("GET", base+"/invoices", owner, nil)
	e.want(code, 200, m)
	if len(list(m)) != 0 {
		t.Fatalf("tagihan penghuni keluar tidak boleh muncul di daftar aktif: %v", m)
	}
	code, m = e.do("GET", base+"/invoices?tenancy_status=ended", owner, nil)
	e.want(code, 200, m)
	if len(list(m)) == 0 || list(m)[0].(map[string]any)["tenancy_status"] != "ended" {
		t.Fatalf("tagihan penghuni keluar harus tersimpan di arsip: %v", m)
	}
	code, m = e.do("GET", base+"/rooms", owner, nil)
	e.want(code, 200, m)
	if st := list(m)[0].(map[string]any)["status"]; st != "available" {
		t.Fatalf("kamar setelah penghuni keluar = %v, mau available", st)
	}

	// 10. pengelola dapat mengakhiri sewa penghuni, tetapi tidak dapat mengeluarkan pemilik.
	resident2, resident2Email := e.register("penghuni2")
	code, m = e.do("POST", base+"/tenancies", owner, map[string]any{
		"room_id": room, "resident_email": resident2Email, "start_date": todayStr,
		"lease_type": "monthly", "due_day": 5,
	})
	e.want(code, 201, m)
	tenancy2ID := idOf(m)
	var ownerID int64
	if err := e.conn.QueryRow(`SELECT id FROM users WHERE email = ?`, ownerEmail).Scan(&ownerID); err != nil {
		t.Fatal(err)
	}
	if code, _ := e.do("POST", fmt.Sprintf("%s/tenancies/%d/end", base, tenancy2ID), resident2, map[string]any{}); code != 403 {
		t.Fatalf("penghuni tidak boleh mengakhiri/mengeluarkan penghuni lain, dapat %d", code)
	}
	if code, _ := e.do("DELETE", fmt.Sprintf("%s/members/%d", base, ownerID), resident2, nil); code != 403 {
		t.Fatalf("penghuni tidak boleh mengeluarkan pemilik, dapat %d", code)
	}
	if code, _ := e.do("DELETE", fmt.Sprintf("%s/members/%d", base, ownerID), managerTok, nil); code != 403 {
		t.Fatalf("pengelola tidak boleh mengeluarkan pemilik, dapat %d", code)
	}
	code, m = e.do("POST", fmt.Sprintf("%s/tenancies/%d/end", base, tenancy2ID), managerTok, map[string]any{})
	e.want(code, 200, m)
	if revoked := m["data"].(map[string]any)["access_revoked"]; revoked != true {
		t.Fatalf("akses penghuni kedua harus dicabut setelah sewa berakhir: %v", m)
	}
	var resident2ID int64
	if err := e.conn.QueryRow(`SELECT id FROM users WHERE email = ?`, resident2Email).Scan(&resident2ID); err != nil {
		t.Fatal(err)
	}
	if _, err := e.conn.Exec(`INSERT INTO kos_members (kos_id, user_id, role) VALUES (?, ?, 'resident')`, kos, resident2ID); err != nil {
		t.Fatal(err)
	}
	if code, m := e.do("GET", "/api/me/kos", resident2, nil); code != 200 || len(list(m)) != 0 {
		t.Fatalf("anggota lama yang sewanya sudah berakhir tidak boleh tampil di /app: status=%d body=%v", code, m)
	}
	if code, _ := e.do("GET", base, resident2, nil); code != 403 {
		t.Fatalf("anggota lama yang sewanya sudah berakhir tidak boleh membuka kos, dapat %d", code)
	}
	code, m = e.do("DELETE", fmt.Sprintf("%s/tenancies/%d/access", base, tenancy2ID), managerTok, nil)
	e.want(code, 204, m)
	if code, _ := e.do("GET", base, resident2, nil); code != 403 {
		t.Fatalf("akses anggota lama harus dicabut, dapat %d", code)
	}

	// Hanya pemilik yang bisa mengeluarkan pengelola; pemilik sendiri tidak dapat dikeluarkan.
	if code, _ := e.do("DELETE", fmt.Sprintf("%s/members/%d", base, ownerID), owner, nil); code != 409 {
		t.Fatalf("pemilik tidak boleh dikeluarkan, dapat %d", code)
	}
	code, m = e.do("DELETE", fmt.Sprintf("%s/members/%d", base, func() int64 {
		var id int64
		if err := e.conn.QueryRow(`SELECT user_id FROM kos_members WHERE kos_id = ? AND role = 'manager'`, kos).Scan(&id); err != nil {
			t.Fatal(err)
		}
		return id
	}()), owner, nil)
	e.want(code, 204, m)
	if code, _ := e.do("GET", base, managerTok, nil); code != 403 {
		t.Fatalf("pengelola yang dikeluarkan harus kehilangan akses kos, dapat %d", code)
	}

	// 11. dashboard
	code, m = e.do("GET", base+"/summary", owner, nil)
	e.want(code, 200, m)
	if m["data"].(map[string]any)["rooms_total"].(float64) != 1 {
		t.Fatalf("summary rooms_total salah: %v", m)
	}
}

func tenancyEnd(e *env, base, token string, id int64) string {
	e.t.Helper()
	code, m := e.do(http.MethodGet, base+"/tenancies", token, nil)
	e.want(code, 200, m)
	for _, it := range list(m) {
		row := it.(map[string]any)
		if int64(row["id"].(float64)) == id {
			if s, ok := row["end_date"].(string); ok {
				return s
			}
		}
	}
	e.t.Fatal("tenancy tidak ditemukan")
	return ""
}
