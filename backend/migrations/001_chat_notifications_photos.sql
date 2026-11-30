-- Jalankan pada database KosKu (MySQL 8); kolom yang sudah ada tidak diubah.
-- Sengaja tanpa FOREIGN KEY supaya aman terhadap tipe kolom id yang sudah ada.
-- Kalau mau FK, kirim hasil SHOW CREATE TABLE kos; / users; biar tipenya disamakan.

-- 1) Foto kos: dukung URL lama sekaligus nama file upload lokal yang baru.
CREATE TABLE IF NOT EXISTS kos_photos (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kos_id      BIGINT UNSIGNED NOT NULL,
  url         VARCHAR(500)    NULL,
  file_name   VARCHAR(64)     NULL,
  sort_order  INT             NOT NULL DEFAULT 0,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_kos_photos_kos (kos_id, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kos' AND COLUMN_NAME = 'facilities');
SET @ddl := IF(@has_col = 0, 'ALTER TABLE kos ADD COLUMN facilities TEXT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kos_photos' AND COLUMN_NAME = 'url');
SET @ddl := IF(@has_col = 0, 'ALTER TABLE kos_photos ADD COLUMN url VARCHAR(500) NULL', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kos_photos' AND COLUMN_NAME = 'file_name');
SET @ddl := IF(@has_col = 0, 'ALTER TABLE kos_photos ADD COLUMN file_name VARCHAR(64) NULL', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2) Obrolan live per kos.
CREATE TABLE IF NOT EXISTS chat_messages (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kos_id      BIGINT UNSIGNED NOT NULL,
  sender_id   BIGINT UNSIGNED NOT NULL,
  body        TEXT            NOT NULL,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_kos (kos_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) Notifikasi (qty = jumlah kejadian yang digabung, mis. 5 chat baru dari kos yang sama).
CREATE TABLE IF NOT EXISTS notifications (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  kos_id      BIGINT UNSIGNED NULL,
  type        VARCHAR(30)     NOT NULL,
  title       VARCHAR(190)    NOT NULL,
  body        VARCHAR(255)    NOT NULL DEFAULT '',
  link        VARCHAR(255)    NOT NULL DEFAULT '',
  qty         INT             NOT NULL DEFAULT 1,
  is_read     TINYINT(1)      NOT NULL DEFAULT 0,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, is_read, id),
  KEY idx_notif_chat (user_id, kos_id, type, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
