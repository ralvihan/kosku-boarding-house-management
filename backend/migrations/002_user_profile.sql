-- Tambahkan dukungan foto profil tanpa mengubah data pengguna lama.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_file'
);
SET @ddl := IF(@has_col = 0, 'ALTER TABLE users ADD COLUMN avatar_file VARCHAR(64) NULL AFTER phone', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
