-- One-time upgrade for installations created before the public discovery and approval features.
USE kos_platform;

ALTER TABLE kos
  MODIFY status ENUM('draft','pending','verified','suspended','rejected') NOT NULL DEFAULT 'draft';

CREATE TABLE campuses (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name      VARCHAR(150) NOT NULL,
  city      VARCHAR(100) NOT NULL,
  latitude  DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_campus_name_city (name, city)
) ENGINE=InnoDB;

CREATE TABLE kos_registration_requests (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kos_id       BIGINT UNSIGNED NOT NULL,
  applicant_id BIGINT UNSIGNED NOT NULL,
  status       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  review_note  VARCHAR(255) NULL,
  reviewed_by  BIGINT UNSIGNED NULL,
  reviewed_at  DATETIME NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kos_registration_kos (kos_id),
  KEY idx_kos_registration_status (status, created_at),
  KEY idx_kos_registration_applicant (applicant_id, status),
  CONSTRAINT fk_kos_registration_kos FOREIGN KEY (kos_id) REFERENCES kos (id) ON DELETE CASCADE,
  CONSTRAINT fk_kos_registration_applicant FOREIGN KEY (applicant_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_kos_registration_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB;

ALTER TABLE tenancies ADD COLUMN directory_hidden TINYINT(1) NOT NULL DEFAULT 0;

UPDATE users SET is_super_admin = 0 WHERE email = 'owner@kosku.com';

INSERT INTO campuses (name, city, latitude, longitude) VALUES
  ('Institut Teknologi Bandung', 'Bandung', -6.8914800, 107.6106600),
  ('Universitas Padjadjaran', 'Bandung', -6.9264900, 107.7748000),
  ('Universitas Indonesia', 'Depok', -6.3628100, 106.8248900),
  ('Universitas Gadjah Mada', 'Yogyakarta', -7.7705800, 110.3774600),
  ('Institut Teknologi Sepuluh Nopember', 'Surabaya', -7.2820000, 112.7950000),
  ('Universitas Brawijaya', 'Malang', -7.9524900, 112.6144600);
