-- Menjamin pilihan lookup yang diwajibkan tersedia tanpa menghapus data lama.
INSERT INTO locations (name) VALUES ('Lab 1') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO locations (name) VALUES ('Lab 2') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO locations (name) VALUES ('Ruang Staf') ON DUPLICATE KEY UPDATE name=VALUES(name);

-- Pertahankan ID dan seluruh foreign key saat normalisasi ejaan lokasi lama.
UPDATE locations
SET name='Ruang Staf'
WHERE name='Ruang Staff'
  AND NOT EXISTS (SELECT 1 FROM locations WHERE name='Ruang Staf');

INSERT INTO asset_categories (name) VALUES ('Jaringan') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO asset_categories (name) VALUES ('Komputer') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO asset_categories (name) VALUES ('Perlengkapan') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO asset_categories (name) VALUES ('Multimedia') ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO asset_categories (name) VALUES ('Kelistrikan') ON DUPLICATE KEY UPDATE name=VALUES(name);
