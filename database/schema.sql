-- ============================================================
-- Platform Kos (multi-tenant) - MySQL 8.0.16+
-- Prinsip:
--  1. Semua tabel internal punya kos_id (tenant key).
--  2. Relasi antar tabel internal pakai FK komposit (id, kos_id)
--     supaya data kos A tidak mungkin nyambung ke data kos B.
--  3. Role nempel ke kos lewat kos_members, bukan ke user.
--  4. Uang disimpan sebagai BIGINT (rupiah, tanpa desimal).
-- ============================================================

CREATE DATABASE IF NOT EXISTS kos_platform
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kos_platform;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- AUTH
-- ------------------------------------------------------------
CREATE TABLE users (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(100) NOT NULL,
  email          VARCHAR(191) NOT NULL,
  phone          VARCHAR(20) NULL,
  avatar_file    VARCHAR(64) NULL,
  password_hash  VARCHAR(255) NOT NULL,
  is_super_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE refresh_tokens (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     BIGINT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  revoked_at  DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_refresh_token_hash (token_hash),
  KEY idx_refresh_user (user_id),
  CONSTRAINT fk_refresh_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- TENANT: KOS
-- ------------------------------------------------------------
CREATE TABLE kos (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(150) NOT NULL,
  slug          VARCHAR(160) NOT NULL,
  description   TEXT NULL,
  address       VARCHAR(255) NOT NULL,
  city          VARCHAR(100) NOT NULL,
  district      VARCHAR(100) NULL,
  latitude      DECIMAL(10,7) NULL,
  longitude     DECIMAL(10,7) NULL,
  gender_type   ENUM('putra','putri','campur') NOT NULL DEFAULT 'campur',
  rules         TEXT NULL,
  facilities    TEXT NULL,
  contact_phone VARCHAR(20) NULL,
  -- draft: belum lengkap | pending: nunggu verifikasi | verified: aktif | suspended: diblokir
  status        ENUM('draft','pending','verified','suspended','rejected') NOT NULL DEFAULT 'draft',
  -- pemilik bisa pakai sistem internal tanpa tampil di pencarian publik
  is_listed     TINYINT(1) NOT NULL DEFAULT 0,
  -- Legacy flag; active Pilihan KosKu listings are managed by kos_promotions.
  is_featured   TINYINT(1) NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kos_slug (slug),
  KEY idx_kos_search (status, is_listed, city, gender_type),
  KEY idx_kos_featured (status, is_listed, is_featured, updated_at)
) ENGINE=InnoDB;

CREATE TABLE campuses (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name      VARCHAR(150) NOT NULL,
  city      VARCHAR(100) NOT NULL,
  latitude  DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_campus_name_city (name, city)
) ENGINE=InnoDB;

-- Role per kos. Satu user = satu role per kos.
-- Saat tenancy dibuat, app WAJIB insert baris role 'resident' di sini (dalam satu transaksi).
CREATE TABLE kos_members (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id     BIGINT UNSIGNED NOT NULL,
  user_id    BIGINT UNSIGNED NOT NULL,
  role       ENUM('owner','manager','resident') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_member_kos_user (kos_id, user_id),
  KEY idx_member_user (user_id),
  CONSTRAINT fk_member_kos  FOREIGN KEY (kos_id)  REFERENCES kos (id)   ON DELETE CASCADE,
  CONSTRAINT fk_member_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE kos_registration_requests (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id      BIGINT UNSIGNED NOT NULL,
  applicant_id BIGINT UNSIGNED NOT NULL,
  status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  review_note VARCHAR(255) NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kos_registration_kos (kos_id),
  KEY idx_kos_registration_status (status, created_at),
  KEY idx_kos_registration_applicant (applicant_id, status),
  CONSTRAINT fk_kos_registration_kos FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_kos_registration_applicant FOREIGN KEY (applicant_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_kos_registration_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE kos_promotion_settings (
  id                    TINYINT UNSIGNED NOT NULL,
  price                 BIGINT UNSIGNED NOT NULL DEFAULT 50000,
  duration_days         SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  payment_instructions  TEXT NOT NULL,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

INSERT INTO kos_promotion_settings (id, price, duration_days, payment_instructions)
VALUES (1, 50000, 30, '');

CREATE TABLE kos_promotions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id        BIGINT UNSIGNED NOT NULL,
  owner_id      BIGINT UNSIGNED NOT NULL,
  amount        BIGINT UNSIGNED NOT NULL,
  duration_days SMALLINT UNSIGNED NOT NULL,
  proof_file    VARCHAR(64) NOT NULL,
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_note    VARCHAR(500) NULL,
  decided_by    BIGINT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at    DATETIME NULL,
  starts_at     DATETIME NULL,
  expires_at    DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_kos_promotions_kos_status (kos_id, status, expires_at),
  KEY idx_kos_promotions_status_created (status, created_at),
  KEY idx_kos_promotions_owner (owner_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE kos_promotion_events (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  promotion_id  BIGINT UNSIGNED NOT NULL,
  event_type    ENUM('view','click') NOT NULL,
  occurred_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_promotion_events_promotion_type_time (promotion_id, event_type, occurred_at),
  CONSTRAINT fk_promotion_event_promotion FOREIGN KEY (promotion_id) REFERENCES kos_promotions (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Kode undangan buat pengelola (penghuni ditambahkan lewat pembuatan tenancy pakai email)
CREATE TABLE kos_invites (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id     BIGINT UNSIGNED NOT NULL,
  code       VARCHAR(32) NOT NULL,
  role       ENUM('manager','resident') NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  used_by    BIGINT UNSIGNED NULL,
  used_at    DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invite_code (code),
  KEY idx_invite_kos (kos_id),
  CONSTRAINT fk_invite_kos     FOREIGN KEY (kos_id)     REFERENCES kos (id)   ON DELETE CASCADE,
  CONSTRAINT fk_invite_creator FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_invite_used_by FOREIGN KEY (used_by)    REFERENCES users (id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- FASILITAS
-- ------------------------------------------------------------
CREATE TABLE facilities (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name  VARCHAR(80) NOT NULL,
  scope ENUM('kos','room') NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_facility (name, scope)
) ENGINE=InnoDB;

CREATE TABLE kos_facilities (
  kos_id      BIGINT UNSIGNED NOT NULL,
  facility_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (kos_id, facility_id),
  CONSTRAINT fk_kf_kos      FOREIGN KEY (kos_id)      REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_kf_facility FOREIGN KEY (facility_id) REFERENCES facilities (id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- TIPE KAMAR & KAMAR
-- ------------------------------------------------------------
CREATE TABLE room_types (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id        BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(100) NOT NULL,
  price_monthly BIGINT UNSIGNED NOT NULL,
  size_m2       DECIMAL(5,1) NULL,
  description   TEXT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_room_types_id_kos (id, kos_id),
  KEY idx_room_types_kos (kos_id, price_monthly),
  CONSTRAINT fk_rt_kos FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE room_type_facilities (
  room_type_id BIGINT UNSIGNED NOT NULL,
  facility_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (room_type_id, facility_id),
  CONSTRAINT fk_rtf_type     FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE CASCADE,
  CONSTRAINT fk_rtf_facility FOREIGN KEY (facility_id)  REFERENCES facilities (id)
) ENGINE=InnoDB;

CREATE TABLE rooms (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id       BIGINT UNSIGNED NOT NULL,
  room_type_id BIGINT UNSIGNED NOT NULL,
  number       VARCHAR(20) NOT NULL,
  floor        TINYINT NULL,
  -- status 'occupied' dihitung dari tenancy aktif; kolom ini buat available/maintenance
  status       ENUM('available','occupied','maintenance') NOT NULL DEFAULT 'available',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_id_kos (id, kos_id),
  UNIQUE KEY uq_room_number (kos_id, number),
  KEY idx_rooms_status (kos_id, status),
  CONSTRAINT fk_room_kos  FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_room_type FOREIGN KEY (room_type_id, kos_id) REFERENCES room_types (id, kos_id)
) ENGINE=InnoDB;

CREATE TABLE kos_photos (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id       BIGINT UNSIGNED NOT NULL,
  room_type_id BIGINT UNSIGNED NULL,
  url          VARCHAR(500) NULL,
  file_name    VARCHAR(64) NULL,
  sort_order   SMALLINT NOT NULL DEFAULT 0,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_photos_kos (kos_id, sort_order),
  CONSTRAINT fk_photo_kos  FOREIGN KEY (kos_id)       REFERENCES kos (id)        ON DELETE CASCADE,
  CONSTRAINT fk_photo_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE chat_messages (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id     BIGINT UNSIGNED NOT NULL,
  sender_id  BIGINT UNSIGNED NOT NULL,
  body       TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_chat_kos (kos_id, id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    BIGINT UNSIGNED NOT NULL,
  kos_id     BIGINT UNSIGNED NULL,
  type       VARCHAR(30) NOT NULL,
  title      VARCHAR(190) NOT NULL,
  body       VARCHAR(255) NOT NULL DEFAULT '',
  link       VARCHAR(255) NOT NULL DEFAULT '',
  qty        INT NOT NULL DEFAULT 1,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notif_user (user_id, is_read, id),
  KEY idx_notif_chat (user_id, kos_id, type, is_read)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- SIKLUS PENGHUNI (inti aplikasi)
-- ------------------------------------------------------------
CREATE TABLE tenancies (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id         BIGINT UNSIGNED NOT NULL,
  room_id        BIGINT UNSIGNED NOT NULL,
  user_id        BIGINT UNSIGNED NOT NULL,
  start_date     DATE NOT NULL,
  end_date       DATE NULL,
  lease_type     ENUM('monthly','fixed') NOT NULL DEFAULT 'monthly', -- monthly: lanjut otomatis | fixed: ada end_date
  due_day        TINYINT UNSIGNED NOT NULL DEFAULT 1,       -- tanggal jatuh tempo tiap bulan (1-28)
  monthly_price  BIGINT UNSIGNED NOT NULL,                  -- harga yang disepakati (snapshot)
  deposit_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  deposit_status ENUM('none','held','refunded','forfeited') NOT NULL DEFAULT 'none',
  status         ENUM('pending','active','ended') NOT NULL DEFAULT 'pending',
  directory_hidden TINYINT(1) NOT NULL DEFAULT 0,
  notes          TEXT NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- trik: satu kamar hanya boleh punya 1 tenancy aktif
  active_room_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'active', room_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tenancies_id_kos (id, kos_id),
  UNIQUE KEY uq_one_active_per_room (active_room_id),
  KEY idx_tenancy_kos_status (kos_id, status),
  KEY idx_tenancy_user (user_id),
  CONSTRAINT fk_tenancy_kos  FOREIGN KEY (kos_id)  REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_tenancy_room FOREIGN KEY (room_id, kos_id) REFERENCES rooms (id, kos_id),
  CONSTRAINT fk_tenancy_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT chk_due_day CHECK (due_day BETWEEN 1 AND 28)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- TAGIHAN & PEMBAYARAN
-- ------------------------------------------------------------
CREATE TABLE invoices (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id      BIGINT UNSIGNED NOT NULL,
  tenancy_id  BIGINT UNSIGNED NOT NULL,
  period      DATE NOT NULL,                                -- selalu tanggal 1 bulan tagihan
  amount      BIGINT UNSIGNED NOT NULL,
  due_date    DATE NOT NULL,
  promised_date DATE NULL,                                  -- tanggal janji bayar (dispensasi tunda)
  status      ENUM('unpaid','pending_verification','partial','paid','waived','cancelled') NOT NULL DEFAULT 'unpaid',
  paid_at     DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoices_id_kos (id, kos_id),
  UNIQUE KEY uq_invoice_period (tenancy_id, period),        -- cegah tagihan ganda per bulan
  KEY idx_invoice_kos_status (kos_id, status, due_date),
  CONSTRAINT fk_invoice_kos     FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_invoice_tenancy FOREIGN KEY (tenancy_id, kos_id) REFERENCES tenancies (id, kos_id)
) ENGINE=InnoDB;

-- "Telat" tidak disimpan: sisa tagihan > 0 AND COALESCE(promised_date, due_date) < CURDATE()

CREATE TABLE payments (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id       BIGINT UNSIGNED NOT NULL,
  invoice_id   BIGINT UNSIGNED NOT NULL,
  amount       BIGINT UNSIGNED NOT NULL,
  method       ENUM('transfer','cash') NOT NULL DEFAULT 'transfer',
  proof_url    VARCHAR(500) NULL,
  status       ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
  note         VARCHAR(255) NULL,
  confirmed_by BIGINT UNSIGNED NULL,
  confirmed_at DATETIME NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payment_kos_status (kos_id, status),
  KEY idx_payment_invoice (invoice_id),
  CONSTRAINT fk_payment_kos     FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_invoice FOREIGN KEY (invoice_id, kos_id) REFERENCES invoices (id, kos_id),
  CONSTRAINT fk_payment_confirm FOREIGN KEY (confirmed_by) REFERENCES users (id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- KERINGANAN TAGIHAN (tunda / kurangi / putihkan)
-- Tidak pernah diedit atau dihapus, hanya ditambah.
-- ------------------------------------------------------------
CREATE TABLE invoice_adjustments (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id        BIGINT UNSIGNED NOT NULL,
  invoice_id    BIGINT UNSIGNED NOT NULL,
  type          ENUM('extend','reduce','waive') NOT NULL,
  amount        BIGINT UNSIGNED NOT NULL DEFAULT 0,       -- nominal yang dikurangi (reduce/waive)
  promised_date DATE NULL,                                -- tanggal janji baru (extend)
  reason        VARCHAR(255) NOT NULL,
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  requested_by  BIGINT UNSIGNED NOT NULL,
  approved_by   BIGINT UNSIGNED NULL,
  approved_at   DATETIME NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_adj_kos_status (kos_id, status),
  KEY idx_adj_invoice (invoice_id),
  CONSTRAINT fk_adj_kos       FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_adj_invoice   FOREIGN KEY (invoice_id, kos_id) REFERENCES invoices (id, kos_id),
  CONSTRAINT fk_adj_requested FOREIGN KEY (requested_by) REFERENCES users (id),
  CONSTRAINT fk_adj_approved  FOREIGN KEY (approved_by)  REFERENCES users (id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PENGAJUAN PERPANJANG / KELUAR
-- ------------------------------------------------------------
CREATE TABLE tenancy_requests (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id             BIGINT UNSIGNED NOT NULL,
  tenancy_id         BIGINT UNSIGNED NOT NULL,
  type               ENUM('renew','checkout') NOT NULL,
  requested_months   SMALLINT UNSIGNED NULL,
  requested_end_date DATE NULL,
  proposed_price     BIGINT UNSIGNED NULL,
  status             ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  note               VARCHAR(255) NULL,
  requested_by       BIGINT UNSIGNED NOT NULL,
  decided_by         BIGINT UNSIGNED NULL,
  decided_at         DATETIME NULL,
  created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_req_kos_status (kos_id, status),
  KEY idx_req_tenancy (tenancy_id),
  CONSTRAINT fk_req_kos       FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_req_tenancy   FOREIGN KEY (tenancy_id, kos_id) REFERENCES tenancies (id, kos_id),
  CONSTRAINT fk_req_requested FOREIGN KEY (requested_by) REFERENCES users (id),
  CONSTRAINT fk_req_decided   FOREIGN KEY (decided_by)   REFERENCES users (id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- KOMUNIKASI INTERNAL
-- ------------------------------------------------------------
CREATE TABLE announcements (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id     BIGINT UNSIGNED NOT NULL,
  author_id  BIGINT UNSIGNED NOT NULL,
  title      VARCHAR(150) NOT NULL,
  body       TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_announce_kos (kos_id, created_at),
  CONSTRAINT fk_announce_kos    FOREIGN KEY (kos_id)    REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_announce_author FOREIGN KEY (author_id) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE announcement_edits (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  announcement_id BIGINT UNSIGNED NOT NULL,
  editor_id       BIGINT UNSIGNED NOT NULL,
  previous_title  VARCHAR(150) NOT NULL,
  previous_body   TEXT NOT NULL,
  edited_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_announcement_edits_announcement (announcement_id, edited_at),
  CONSTRAINT fk_announcement_edits_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (id) ON DELETE CASCADE,
  CONSTRAINT fk_announcement_edits_editor FOREIGN KEY (editor_id) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE complaints (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id      BIGINT UNSIGNED NOT NULL,
  tenancy_id  BIGINT UNSIGNED NOT NULL,
  title       VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  status      ENUM('open','in_progress','resolved') NOT NULL DEFAULT 'open',
  resolved_at DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_complaint_kos_status (kos_id, status),
  CONSTRAINT fk_complaint_kos     FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_complaint_tenancy FOREIGN KEY (tenancy_id, kos_id) REFERENCES tenancies (id, kos_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PUBLIK: REVIEW & PENGAJUAN SEWA
-- ------------------------------------------------------------
-- Review hanya bisa dari penghuni nyata: 1 review per tenancy.
CREATE TABLE reviews (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id      BIGINT UNSIGNED NOT NULL,
  tenancy_id  BIGINT UNSIGNED NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  comment     TEXT NULL,
  is_visible  TINYINT(1) NOT NULL DEFAULT 1,
  author_hidden TINYINT(1) NOT NULL DEFAULT 1,
  avatar_hidden TINYINT(1) NOT NULL DEFAULT 1,
  owner_reply TEXT NULL,
  owner_reply_at DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_review_tenancy (tenancy_id),
  KEY idx_review_kos (kos_id, is_visible),
  CONSTRAINT fk_review_kos     FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_review_tenancy FOREIGN KEY (tenancy_id, kos_id) REFERENCES tenancies (id, kos_id),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE review_likes (
  review_id  BIGINT UNSIGNED NOT NULL,
  user_id    BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id, user_id),
  KEY idx_review_like_user (user_id),
  CONSTRAINT fk_review_like_review FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE CASCADE,
  CONSTRAINT fk_review_like_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rental_inquiries (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id       BIGINT UNSIGNED NOT NULL,
  room_type_id BIGINT UNSIGNED NULL,
  user_id      BIGINT UNSIGNED NULL,                        -- NULL = pengunjung tanpa akun
  name         VARCHAR(100) NOT NULL,
  phone        VARCHAR(20) NOT NULL,
  message      TEXT NULL,
  status       ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_inquiry_kos_status (kos_id, status),
  CONSTRAINT fk_inquiry_kos  FOREIGN KEY (kos_id)       REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_inquiry_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE SET NULL,
  CONSTRAINT fk_inquiry_user FOREIGN KEY (user_id)      REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO campuses (name, city, latitude, longitude) VALUES
  ('Institut Teknologi Bandung', 'Bandung', -6.8914800, 107.6106600),
  ('Universitas Padjadjaran', 'Bandung', -6.9264900, 107.7748000),
  ('Universitas Indonesia', 'Depok', -6.3628100, 106.8248900),
  ('Universitas Gadjah Mada', 'Yogyakarta', -7.7705800, 110.3774600),
  ('Institut Teknologi Sepuluh Nopember', 'Surabaya', -7.2820000, 112.7950000),
  ('Universitas Brawijaya', 'Malang', -7.9524900, 112.6144600);

-- ------------------------------------------------------------
-- SEED: master fasilitas
-- ------------------------------------------------------------
INSERT INTO facilities (name, scope) VALUES
  ('WiFi', 'kos'), ('Parkir Motor', 'kos'), ('Parkir Mobil', 'kos'),
  ('Dapur Bersama', 'kos'), ('Laundry', 'kos'), ('CCTV', 'kos'),
  ('Security 24 Jam', 'kos'), ('Musholla', 'kos'), ('Ruang Tamu', 'kos'),
  ('AC', 'room'), ('Kipas Angin', 'room'), ('Kamar Mandi Dalam', 'room'),
  ('Kasur', 'room'), ('Lemari', 'room'), ('Meja Belajar', 'room'),
  ('Water Heater', 'room'), ('Jendela', 'room');
