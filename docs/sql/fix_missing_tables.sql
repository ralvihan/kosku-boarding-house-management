CREATE TABLE IF NOT EXISTS kos_registration_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kos_id BIGINT UNSIGNED NOT NULL,
  applicant_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  review_note VARCHAR(255) NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_krr_status (status),
  KEY idx_krr_kos (kos_id),
  KEY idx_krr_applicant (applicant_id)
);

CREATE TABLE IF NOT EXISTS campuses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  city VARCHAR(100) NOT NULL,
  latitude DOUBLE NOT NULL,
  longitude DOUBLE NOT NULL
);

INSERT INTO campuses (name, city, latitude, longitude)
SELECT c.name, c.city, c.latitude, c.longitude FROM (
  SELECT 'Universitas Indonesia' AS name, 'Depok' AS city, -6.3628 AS latitude, 106.8272 AS longitude
  UNION ALL SELECT 'Institut Teknologi Bandung', 'Bandung', -6.8915, 107.6107
  UNION ALL SELECT 'Institut Teknologi Sepuluh Nopember', 'Surabaya', -7.2819, 112.7948
  UNION ALL SELECT 'Telkom University', 'Bandung', -6.9731, 107.6300
  UNION ALL SELECT 'Universitas Padjadjaran', 'Sumedang', -6.9287, 107.7716
  UNION ALL SELECT 'Universitas Gadjah Mada', 'Sleman', -7.7713, 110.3774
  UNION ALL SELECT 'Universitas Brawijaya', 'Malang', -7.9522, 112.6137
  UNION ALL SELECT 'Universitas Airlangga', 'Surabaya', -7.2680, 112.7845
  UNION ALL SELECT 'Universitas Diponegoro', 'Semarang', -7.0511, 110.4380
  UNION ALL SELECT 'Institut Pertanian Bogor', 'Bogor', -6.5586, 106.7283
  UNION ALL SELECT 'Bina Nusantara University', 'Jakarta Barat', -6.2016, 106.7815
  UNION ALL SELECT 'Universitas Trisakti', 'Jakarta Barat', -6.1688, 106.7908
  UNION ALL SELECT 'Universitas Negeri Jakarta', 'Jakarta Timur', -6.1941, 106.8789
  UNION ALL SELECT 'Universitas Pendidikan Indonesia', 'Bandung', -6.8605, 107.5902
) AS c
WHERE NOT EXISTS (SELECT 1 FROM campuses);

CREATE TABLE IF NOT EXISTS reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kos_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT NOT NULL,
  comment TEXT NULL,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reviews_kos (kos_id)
);

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenancies' AND COLUMN_NAME = 'directory_hidden');
SET @ddl := IF(@has_col = 0, 'ALTER TABLE tenancies ADD COLUMN directory_hidden TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
