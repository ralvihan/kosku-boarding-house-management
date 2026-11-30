CREATE TABLE IF NOT EXISTS kos_promotion_settings (
  id                    TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  price                 BIGINT UNSIGNED NOT NULL DEFAULT 50000,
  duration_days         SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  payment_instructions  TEXT NOT NULL,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO kos_promotion_settings (id, price, duration_days, payment_instructions)
VALUES (1, 50000, 30, '');

CREATE TABLE IF NOT EXISTS kos_promotions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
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
  KEY idx_kos_promotions_kos_status (kos_id, status, expires_at),
  KEY idx_kos_promotions_status_created (status, created_at),
  KEY idx_kos_promotions_owner (owner_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
