-- Tambahkan dukungan nama tersamarkan, balasan pemilik, dan like ulasan.
SET @has_author_hidden := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'author_hidden'
);
SET @ddl := IF(@has_author_hidden = 0, 'ALTER TABLE reviews ADD COLUMN author_hidden TINYINT(1) NOT NULL DEFAULT 1 AFTER is_visible', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_owner_reply := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'owner_reply'
);
SET @ddl := IF(@has_owner_reply = 0, 'ALTER TABLE reviews ADD COLUMN owner_reply TEXT NULL AFTER author_hidden', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_owner_reply_at := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = 'owner_reply_at'
);
SET @ddl := IF(@has_owner_reply_at = 0, 'ALTER TABLE reviews ADD COLUMN owner_reply_at DATETIME NULL AFTER owner_reply', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS review_likes (
  review_id  BIGINT UNSIGNED NOT NULL,
  user_id    BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id, user_id),
  KEY idx_review_like_user (user_id),
  CONSTRAINT fk_review_like_review FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE CASCADE,
  CONSTRAINT fk_review_like_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
