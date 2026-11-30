# KosKu

Platform manajemen kos multi-tenant: satu aplikasi, banyak kos, data tiap kos terisolasi.
Stack: **Go (Gin) + MySQL + Vue 3 (Vite, JavaScript)**.

## Struktur Folder & File

Struktur proyek sudah dirapikan ke dalam subfolder modular standar industri (*Clean Layout*) yang terpisah antara backend, frontend, dan database:

```text
kosku/
├── backend/                   # Backend API (Go 1.22)
│   ├── main.go                # Titik masuk aplikasi, graceful shutdown & embed UI
│   ├── ui_embed.go            # Meng-embed folder dist ke dalam binary Go
│   ├── integration_test.go    # Pengujian integrasi otomatis antar tenant
│   ├── go.mod                 # Go modules definition
│   ├── dist/                  # Direktori hasil build frontend (otomatis di-embed)
│   └── internal/              # Arsitektur internal modular (terpisah per tanggung jawab)
│       ├── config/            # config.go (parsing .env di backend & root)
│       ├── auth/              # auth.go (JWT, token hash & password bcrypt)
│       ├── db/                # db.go (koneksi pool MySQL)
│       ├── store/             # Lapisan akses data & query SQL:
│       │   ├── store.go       # Base struct Store & error mapping
│       │   ├── users.go       # CRUD user & refresh tokens
│       │   ├── kos.go         # Manajemen data kos & invites
│       │   ├── rooms.go       # Tipe kamar & nomor kamar
│       │   ├── tenancies.go   # Kontrak sewa & check-in/out
│       │   ├── invoices.go    # Tagihan bulanan & keterlambatan
│       │   ├── payments.go    # Pembayaran & verifikasi bukti bayar
│       │   ├── requests.go    # Pengajuan perpanjang sewa & keluar
│       │   ├── members.go     # Anggota & staf pengelola kos
│       │   └── misc.go        # Pengumuman & summary dashboard
│       ├── handler/           # Transport layer HTTP (Gin controller):
│       │   ├── handler.go     # Base struct Handler & JSON helper
│       │   ├── auth.go        # Handler register, login, refresh, profile
│       │   ├── billing.go     # Handler tagihan, pembayaran, & adjustment
│       │   ├── kos.go         # Handler kos, kamar, sewa, pengumuman
│       │   ├── upload.go      # Upload & verifikasi MIME type bukti bayar
│       │   ├── middleware.go  # KosScope (tenant isolation), AuthRequired, rate limiter
│       │   ├── spa.go         # Handler penyaji Single Page Application
│       │   └── router.go      # Gin router generator
│       └── jobs/              # jobs.go (penjadwal background tagihan otomatis)
│
├── frontend/                  # Frontend UI (Vue 3 + Vite)
│   ├── index.html             # HTML entry point
│   ├── vite.config.js         # Konfigurasi Vite (proxy /api, output ../backend/dist, alias @)
│   ├── package.json           # Dependensi Node.js
│   ├── package-lock.json
│   └── src/
│       ├── main.js            # Inisialisasi Vue & Pinia
│       ├── App.vue            # Root component
│       ├── assets/            # File stylesheet global (style.css)
│       ├── layouts/           # Template layout (KosLayout.vue)
│       ├── router/            # Rute Vue Router (index.js)
│       ├── services/          # HTTP client API & format rupiah/tanggal (api.js, format.js)
│       ├── stores/            # State management Pinia (auth.js, kos.js)
│       └── views/             # Semua tampilan/halaman aplikasi (*View.vue)
│           ├── LandingView.vue       # Pencarian publik & rekomendasi jarak
│           ├── AdminView.vue         # Persetujuan pendaftaran kos
│           └── ResidentsView.vue     # Direktori penghuni per kos
│
├── database/                  # Skrip & skema database
│   └── schema.sql             # Skema MySQL lengkap dengan FK komposit multi-tenant
│   └── migration_2026_11.sql  # Upgrade satu kali untuk database yang sudah ada
├── .env                       # Environment variables aktif
├── .env.example               # Template environment variables
├── .gitignore                 # Konfigurasi ignore file & direktori
├── build.bat                  # Skrip build single binary Windows (.exe)
└── build.sh                   # Skrip build binary Linux/macOS
```

## Cara Menjalankan Aplikasi (Development)
Pastikan **MySQL di Laragon sudah aktif** (*Start All*).

Buka **dua jendela terminal**:

1. **Terminal 1 (Backend API Go)**:
   ```bash
   cd backend
   go run .
   ```
   > API akan aktif di `http://localhost:8080`
   >
   > Backend Go tidak hot-reload. Setelah ada perubahan kode backend, hentikan
   > proses lama dengan `Ctrl+C` di terminal ini lalu jalankan kembali `go run .`.
   >
   > Jika muncul `bind: address already in use` / port 8080 sudah dipakai, hentikan
   > server lama dengan `Ctrl+C` di terminal yang menjalankannya. Alternatifnya,
   > jalankan backend di port lain:
   > ```bash
   > PORT=8081 go run .
   > ```

2. **Terminal 2 (Frontend Vue)**:
   ```bash
   cd frontend
   npm run dev
   ```
   > Frontend akan aktif di `http://localhost:5173`
   >
   > Jika backend memakai port 8081, gunakan:
   > ```bash
   > VITE_API_PROXY_TARGET=http://localhost:8081 npm run dev
   > ```
   > `npm ci` tidak perlu dijalankan setiap kali memulai aplikasi. Jika gagal
   > dengan `EPERM`, hentikan Vite yang masih berjalan dan ulangi instalasi;
   > bila dependensi sudah tersedia, langsung jalankan `npm run dev`.

3. **Buka di Browser**:
   Buka **http://localhost:5173**

Landing page dan pencarian kos dapat dibuka tanpa login. Jarak rekomendasi pribadi memakai lokasi browser setelah pengguna memberi izin; jarak kampus memakai koordinat kampus dan lokasi kos. Pemilik kos perlu mengisi koordinat lokasi agar bisa masuk ke rekomendasi berbasis jarak.

### Persetujuan kos dan pemisahan akses

Pendaftaran kos membuat pengajuan berstatus menunggu, bukan langsung memberi akses pemilik. Admin platform (akun `is_super_admin`) meninjau pengajuan melalui **Admin platform**. Setelah disetujui, pemohon mendapat role `owner` pada kos tersebut dan kos dapat tampil di landing page. Admin platform tidak otomatis menjadi pemilik/anggota kos; akses internal kos tetap berdasarkan role anggota dan pemeriksaan tenant.

Admin platform dapat melihat daftar semua kos. Pemilik kos terverifikasi dapat mengajukan promosi **Pilihan KosKu** dengan mengunggah bukti transfer sebesar Rp50.000 untuk 30 hari. Setelah admin platform memverifikasi bukti, kos otomatis tampil di section tersebut sampai masa promosi berakhir. Admin mengatur tujuan pembayaran dari tab **Promosi**; pemilik belum dapat mengajukan promosi sebelum instruksi pembayaran diatur.

Untuk database yang sudah ada, jalankan [database/migration_2026_11.sql](./database/migration_2026_11.sql) **satu kali jika belum pernah dijalankan**, lalu [database/fix_missing_tables.sql](./database/fix_missing_tables.sql) dan migrasi [001](./backend/migrations/001_chat_notifications_photos.sql) sampai [008](./backend/migrations/008_promotion_metrics.sql) secara berurutan. Instalasi yang sudah memakai promosi perlu menjalankan `backend/migrations/008_promotion_metrics.sql` agar pencatatan tayangan dan klik berfungsi. Instalasi baru cukup menggunakan [database/schema.sql](./database/schema.sql). Data kampus contoh mencakup ITB, Unpad, UI, UGM, ITS, dan UB; koordinat kos perlu dilengkapi oleh pemilik.

### Mengisi data demo

Setelah schema/migrasi siap, dari root proyek jalankan:

```bash
mysql -u root -p < database/seed.sql
```

Seeder membuat enam kos terverifikasi di sekitar ITB, Unpad, UI, UGM, ITS, dan UB; satu pengajuan menunggu review; satu pengajuan ditolak; serta akun pemilik, pengelola, penghuni, dan admin. Data transaksinya mencakup kamar, fasilitas, penghuni aktif/nonaktif, tagihan enam bulan terakhir, pembayaran dengan berbagai status, pengajuan, keluhan, ulasan, dan pertanyaan calon penyewa.

**Peringatan:** `database/seed.sql` mengosongkan tabel data aplikasi sebelum mengisi data demo. Jalankan hanya pada database development, bukan database berisi data penting atau production.

Seeder Go di [backend/cmd/seed/main.go](./backend/cmd/seed/main.go) dapat dijalankan dari folder `backend` dengan `go run ./cmd/seed`. Untuk menghapus dan membuat ulang data demo Go saja, jalankan `go run ./cmd/seed -reset`. Reset ini menghapus kos demo dengan slug yang berisi `-demo` dan akun ber-email `@kosku.test`; data lain tidak dihapus. Database harus sudah dimigrasikan. Seeder memakai password `Password123!` dan membuat file bukti transfer demo di `UPLOAD_DIR` (default `backend/uploads/demo-proof.png`) agar tombol **Lihat bukti** bisa diuji.

Perintah `mysql < database/seed.sql` adalah seed berbeda dan mengosongkan seluruh data aplikasi sebelum mengisi demo; semua akun dari SQL seed memakai password `password123`. Jangan jalankan untuk reset data yang ingin dipertahankan. Akun SQL seed utama:

| Peran / contoh | Email |
| --- | --- |
| Admin platform | `admin@kosku.com` |
| Pemilik kos | `budi.owner@kosku.com` |
| Pengelola kos | `dimas.manager@kosku.com` |
| Penghuni | `andi.resident@kosku.com` |
| Penghuni yang menyembunyikan nama | `galih.resident@kosku.com` |
| Pengajuan kos menunggu review | `lala.applicant@kosku.com` |
| Pengajuan kos ditolak | `yoga.applicant@kosku.com` |

Kredensial ini hanya untuk development/demo: jangan gunakan seed tersebut pada production, dan berikan `is_super_admin = 1` hanya ke akun admin platform yang dikelola secara aman. Jangan pernah mengaktifkan flag itu dari form pendaftaran.
Untuk database lama, setelah migrasi pilih akun admin yang sudah diverifikasi lalu aktifkan flag secara manual melalui akses database, misalnya `UPDATE users SET is_super_admin = 1 WHERE email = 'admin@domain-anda';`.

Penghuni aktif dapat mengatur visibilitas nama dari menu **Sewa & tagihan**. Jika ditampilkan, nama disensor di direktori penghuni satu kos; jika disembunyikan, penghuni lain tidak melihat identitasnya. Pemilik tetap melihat nama lengkap. Pengunjung publik hanya menerima ringkasan jumlah/slot kamar, bukan identitas penghuni.

Ulasan dapat dibaca publik. Hanya penghuni aktif yang dapat membuat ulasan; rating dan isi tidak dapat diedit, tetapi penulis dapat menghapus lalu mengirim ulang. Nama dan foto penulis diburamkan secara default dan dapat ditampilkan oleh penulis. Like dibatasi untuk akun owner dan penghuni yang sedang/pernah tinggal di kos tersebut. Pemilik kos dapat membalas satu kali dan menghapus balasannya.

## Build & Deploy (Single Binary)
```cmd
build.bat                              Windows   ->  kosku.exe
sh build.sh                            Linux/Mac -> ./kosku
GOOS=linux GOARCH=amd64 sh build.sh    binary Linux (dari Git Bash/WSL)
```
Proses build akan:
1. Menjalankan `npm run build` di `frontend/` yang menghasilkan file statis ke `backend/dist/`.
2. Menjalankan `go build` di `backend/` yang meng-embed `dist/` ke binary.
3. Menghasilkan file eksekusi final (`kosku.exe` atau `./kosku`) di root.

Di server production, Anda cukup menyalin file binary + `.env` + koneksi ke MySQL.
