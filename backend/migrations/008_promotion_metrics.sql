CREATE TABLE IF NOT EXISTS kos_promotion_events (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  promotion_id  BIGINT UNSIGNED NOT NULL,
  event_type    ENUM('view','click') NOT NULL,
  occurred_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_promotion_events_promotion_type_time (promotion_id, event_type, occurred_at),
  CONSTRAINT fk_promotion_event_promotion FOREIGN KEY (promotion_id) REFERENCES kos_promotions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
