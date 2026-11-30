CREATE TABLE IF NOT EXISTS announcement_edits (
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
