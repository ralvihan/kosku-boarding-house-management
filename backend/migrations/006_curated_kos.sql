ALTER TABLE kos
  ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER is_listed,
  ADD KEY idx_kos_featured (status, is_listed, is_featured, updated_at);
