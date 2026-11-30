-- Tambahkan pilihan blur/unblur foto profil pada ulasan.
SET @has_avatar_hidden := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'avatar_hidden'
);
SET @ddl := IF(@has_avatar_hidden = 0, 'ALTER TABLE reviews ADD COLUMN avatar_hidden TINYINT(1) NOT NULL DEFAULT 1 AFTER author_hidden', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
