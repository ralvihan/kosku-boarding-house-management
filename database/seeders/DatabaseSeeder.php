<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data demo lokal. Semua akun pakai password: password123
 * Jalankan: php artisan migrate:fresh --seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PaymentMethodSeeder::class);

        DB::unprepared(<<<'SQL'
INSERT INTO campuses (name, city, latitude, longitude) VALUES
('Institut Teknologi Bandung', 'Bandung', -6.8914800, 107.6106600),
('Universitas Padjadjaran', 'Bandung', -6.9264900, 107.7748000),
('Universitas Indonesia', 'Depok', -6.3628100, 106.8248900),
('Universitas Gadjah Mada', 'Yogyakarta', -7.7705800, 110.3774600),
('Institut Teknologi Sepuluh Nopember', 'Surabaya', -7.2820000, 112.7950000),
('Universitas Brawijaya', 'Malang', -7.9524900, 112.6144600)
ON DUPLICATE KEY UPDATE latitude = VALUES(latitude), longitude = VALUES(longitude)
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO users (id, name, email, phone, password_hash, is_super_admin) VALUES
(1, 'Admin KosKu', 'admin@kosku.com', '081200000001', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 1),
(2, 'Budi Santoso', 'budi.owner@kosku.com', '081200000002', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(3, 'Tika Maharani', 'tika.owner@kosku.com', '081200000003', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(4, 'Rudi Hermawan', 'rudi.owner@kosku.com', '081200000004', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(5, 'Nisa Anggraini', 'nisa.owner@kosku.com', '081200000005', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(6, 'Doni Prasetyo', 'doni.owner@kosku.com', '081200000006', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(7, 'Maya Kusuma', 'maya.owner@kosku.com', '081200000007', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(8, 'Dimas Saputra', 'dimas.manager@kosku.com', '081200000008', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(9, 'Wulan Pertiwi', 'wulan.manager@kosku.com', '081200000009', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(10, 'Fajar Ramadhan', 'fajar.manager@kosku.com', '081200000010', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(11, 'Intan Lestari', 'intan.manager@kosku.com', '081200000011', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(12, 'Agus Setiawan', 'agus.manager@kosku.com', '081200000012', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(13, 'Lina Aprilia', 'lina.manager@kosku.com', '081200000013', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(14, 'Andi Pratama', 'andi.resident@kosku.com', '081200000014', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(15, 'Rina Maulani', 'rina.resident@kosku.com', '081200000015', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(16, 'Galih Putra', 'galih.resident@kosku.com', '081200000016', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(17, 'Sari Wulandari', 'sari.resident@kosku.com', '081200000017', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(18, 'Dedi Firmansyah', 'dedi.resident@kosku.com', '081200000018', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(19, 'Nanda Putri', 'nanda.resident@kosku.com', '081200000019', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(20, 'Bimo Santoso', 'bimo.resident@kosku.com', '081200000020', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(21, 'Citra Lestari', 'citra.resident@kosku.com', '081200000021', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(22, 'Arif Nugraha', 'arif.resident@kosku.com', '081200000022', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(23, 'Maya Safitri', 'maya.resident@kosku.com', '081200000023', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(24, 'Aldi Kurniawan', 'aldi.resident@kosku.com', '081200000024', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(25, 'Putri Amelia', 'putri.resident@kosku.com', '081200000025', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(26, 'Rizky Hidayat', 'rizky.resident@kosku.com', '081200000026', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(27, 'Novi Aprilia', 'novi.resident@kosku.com', '081200000027', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(28, 'Tono Wijaya', 'tono.alumni@kosku.com', '081200000028', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(29, 'Lala Permata', 'lala.applicant@kosku.com', '081200000029', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0),
(30, 'Yoga Prabowo', 'yoga.applicant@kosku.com', '081200000030', '$2a$10$XXiC4jhZzizBQdc8Zrvt4OStI9GPRBBmz/yPYTHhsvZv0Wy9N6.LK', 0)
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO kos (id, name, slug, description, address, city, district, latitude, longitude, gender_type, rules, contact_phone, status, is_listed) VALUES
(1, 'Griya ITB Dago', 'griya-itb-dago', 'Kos putri nyaman dengan ruang belajar, WiFi stabil, dan akses cepat ke area kampus Dago.', 'Jl. Tubagus Ismail Dalam No. 18', 'Bandung', 'Coblong', -6.8909000, 107.6103000, 'putri', 'Jam malam pukul 23.00. Tamu wajib lapor. Area bersama dijaga tetap bersih.', '081200000002', 'verified', 1),
(2, 'Paviliun Jatinangor', 'paviliun-jatinangor', 'Hunian mahasiswa dekat gerbang Unpad, tersedia kamar AC dan non-AC serta dapur bersama.', 'Jl. Raya Jatinangor No. 42', 'Sumedang', 'Jatinangor', -6.9270000, 107.7731000, 'campur', 'Tamu menginap wajib izin. Dilarang merokok di dalam kamar.', '081200000003', 'verified', 1),
(3, 'Kost Taman UI', 'kost-taman-ui', 'Kos tenang di Depok dengan pilihan kamar ber-AC, parkir luas, dan akses transportasi umum.', 'Jl. H. Asmawi No. 7', 'Depok', 'Beji', -6.3632000, 106.8262000, 'campur', 'Jaga ketenangan setelah pukul 22.00. Penghuni menjaga kunci akses masing-masing.', '081200000004', 'verified', 1),
(4, 'Sakura Residence UGM', 'sakura-residence-ugm', 'Kos modern dekat kawasan UGM, dilengkapi area komunal dan keamanan malam.', 'Jl. Kaliurang Km 5, Gang Cendana No. 9', 'Yogyakarta', 'Depok', -7.7673000, 110.3766000, 'putri', 'Tidak menerima tamu menginap tanpa persetujuan. Sampah dipilah sesuai jadwal.', '081200000005', 'verified', 1),
(5, 'Pondok Keputih ITS', 'pondok-keputih-its', 'Kos mahasiswa dekat ITS dengan kamar praktis, laundry mingguan, dan area parkir motor.', 'Jl. Keputih Tegal No. 15', 'Surabaya', 'Sukolilo', -7.2850000, 112.7970000, 'putra', 'Kunci gerbang ditutup pukul 23.00. Penggunaan dapur mengikuti jadwal penghuni.', '081200000006', 'verified', 1),
(6, 'Wisma Brawijaya', 'wisma-brawijaya', 'Hunian bersih dekat UB dan pusat kuliner, dengan pilihan tipe kamar standar dan premium.', 'Jl. Watumujur No. 21', 'Malang', 'Lowokwaru', -7.9520000, 112.6139000, 'campur', 'Tamu wajib mengisi buku kunjungan. Jaga ketenangan dan kebersihan bersama.', '081200000007', 'verified', 1),
(7, 'Kos Lala - Menunggu Review', 'kos-lala-menunggu-review', 'Contoh pengajuan baru yang menunggu verifikasi admin platform.', 'Jl. Cikutra No. 101', 'Bandung', 'Cibeunying', -6.9005000, 107.6370000, 'campur', 'Data dan dokumen sedang diperiksa oleh admin.', '081200000029', 'pending', 0),
(8, 'Kos Yoga - Perlu Perbaikan', 'kos-yoga-perlu-perbaikan', 'Contoh pengajuan yang ditolak karena informasi lokasi belum dapat diverifikasi.', 'Jl. Melati No. 4', 'Bandung', 'Sukajadi', -6.8850000, 107.5900000, 'putra', 'Pengajuan perlu dilengkapi sebelum dapat diajukan kembali.', '081200000030', 'rejected', 0)
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO kos_registration_requests (id, kos_id, applicant_id, status, review_note, reviewed_by, reviewed_at) VALUES
(1, 1, 2, 'approved', 'Data lokasi dan kepemilikan telah diverifikasi.', 1, DATE_SUB(NOW(), INTERVAL 180 DAY)),
(2, 2, 3, 'approved', 'Informasi kos dan kontak pemilik sudah sesuai.', 1, DATE_SUB(NOW(), INTERVAL 150 DAY)),
(3, 3, 4, 'approved', 'Verifikasi selesai, listing dapat ditampilkan.', 1, DATE_SUB(NOW(), INTERVAL 120 DAY)),
(4, 4, 5, 'approved', 'Dokumen dan koordinat lokasi telah diperiksa.', 1, DATE_SUB(NOW(), INTERVAL 100 DAY)),
(5, 5, 6, 'approved', 'Listing telah lolos pemeriksaan admin.', 1, DATE_SUB(NOW(), INTERVAL 80 DAY)),
(6, 6, 7, 'approved', 'Informasi pengelola terverifikasi.', 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(7, 7, 29, 'pending', NULL, NULL, NULL),
(8, 8, 30, 'rejected', 'Mohon lampirkan titik lokasi dan bukti pengelolaan yang dapat diverifikasi.', 1, DATE_SUB(NOW(), INTERVAL 2 DAY))
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO kos_members (kos_id, user_id, role) VALUES
(1, 2, 'owner'), (1, 8, 'manager'), (1, 14, 'resident'), (1, 15, 'resident'), (1, 16, 'resident'), (1, 28, 'resident'),
(2, 3, 'owner'), (2, 9, 'manager'), (2, 17, 'resident'), (2, 18, 'resident'),
(3, 4, 'owner'), (3, 10, 'manager'), (3, 19, 'resident'), (3, 20, 'resident'), (3, 21, 'resident'),
(4, 5, 'owner'), (4, 11, 'manager'), (4, 22, 'resident'), (4, 23, 'resident'),
(5, 6, 'owner'), (5, 12, 'manager'), (5, 24, 'resident'), (5, 25, 'resident'),
(6, 7, 'owner'), (6, 13, 'manager'), (6, 26, 'resident'), (6, 27, 'resident')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO room_types (id, kos_id, name, price_monthly, size_m2, description) VALUES
(1, 1, 'Deluxe AC', 1850000, 16.0, 'Kamar ber-AC dengan kamar mandi dalam dan meja belajar.'),
(2, 1, 'Standar', 1150000, 12.0, 'Kamar nyaman dengan kipas angin dan fasilitas dasar.'),
(3, 2, 'AC Plus', 1500000, 15.0, 'Kamar AC dengan kamar mandi dalam dan lemari besar.'),
(4, 2, 'Hemat', 850000, 10.0, 'Pilihan ekonomis dekat gerbang kampus.'),
(5, 3, 'Studio UI', 1750000, 16.0, 'Kamar luas ber-AC dengan kamar mandi dalam.'),
(6, 3, 'Kamar Reguler', 1200000, 12.0, 'Kamar berkipas dengan meja belajar dan jendela.'),
(7, 4, 'Sakura Premium', 1650000, 15.0, 'Kamar ber-AC dengan water heater dan lemari.'),
(8, 4, 'Sakura Hemat', 1000000, 11.0, 'Kamar tenang dengan kipas angin dan meja belajar.'),
(9, 5, 'Keputih AC', 1400000, 14.0, 'Kamar AC dengan akses mudah ke area kampus ITS.'),
(10, 5, 'Keputih Reguler', 900000, 11.0, 'Kamar terjangkau dengan fasilitas esensial.'),
(11, 6, 'Brawijaya Premium', 1550000, 15.0, 'Kamar AC dengan kamar mandi dalam dan water heater.'),
(12, 6, 'Brawijaya Standar', 950000, 11.0, 'Kamar standar yang nyaman untuk mahasiswa.')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO rooms (id, kos_id, room_type_id, number, floor, status) VALUES
(1, 1, 1, '101', 1, 'occupied'), (2, 1, 1, '102', 1, 'occupied'),
(3, 1, 2, '103', 1, 'occupied'), (4, 1, 2, '201', 2, 'available'), (5, 1, 2, '202', 2, 'maintenance'),
(6, 2, 3, '101', 1, 'occupied'), (7, 2, 3, '102', 1, 'available'),
(8, 2, 4, '201', 2, 'occupied'), (9, 2, 4, '202', 2, 'available'),
(10, 3, 5, '101', 1, 'occupied'), (11, 3, 5, '102', 1, 'occupied'),
(12, 3, 6, '201', 2, 'occupied'), (13, 3, 6, '202', 2, 'available'), (14, 3, 6, '203', 2, 'maintenance'),
(15, 4, 7, '101', 1, 'occupied'), (16, 4, 7, '102', 1, 'available'),
(17, 4, 8, '201', 2, 'occupied'), (18, 4, 8, '202', 2, 'available'),
(19, 5, 9, '101', 1, 'occupied'), (20, 5, 9, '102', 1, 'available'),
(21, 5, 10, '201', 2, 'occupied'), (22, 5, 10, '202', 2, 'available'),
(23, 6, 11, '101', 1, 'occupied'), (24, 6, 11, '102', 1, 'available'),
(25, 6, 12, '201', 2, 'occupied'), (26, 6, 12, '202', 2, 'available')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO tenancies (id, kos_id, room_id, user_id, start_date, end_date, lease_type, due_day, monthly_price, deposit_amount, deposit_status, status, directory_hidden, notes) VALUES
(1, 1, 1, 14, '2026-03-01', NULL, 'monthly', 5, 1850000, 750000, 'held', 'active', 0, 'Mahasiswa semester akhir.'),
(2, 1, 2, 15, '2026-05-01', NULL, 'monthly', 10, 1850000, 750000, 'held', 'active', 0, 'Menggunakan kamar Deluxe.'),
(3, 1, 3, 16, '2026-07-01', NULL, 'monthly', 15, 1150000, 500000, 'held', 'active', 1, 'Memilih agar nama tidak tampil di direktori penghuni.'),
(4, 1, 4, 28, '2025-08-01', '2026-10-31', 'fixed', 1, 1100000, 500000, 'refunded', 'ended', 0, 'Masa sewa sudah selesai.'),
(5, 2, 6, 17, '2026-02-01', NULL, 'monthly', 7, 1500000, 500000, 'held', 'active', 0, 'Mahasiswa baru Unpad.'),
(6, 2, 8, 18, '2026-06-01', NULL, 'monthly', 12, 850000, 400000, 'held', 'active', 0, 'Menggunakan kamar tipe Hemat.'),
(7, 3, 10, 19, '2026-01-01', NULL, 'monthly', 5, 1750000, 750000, 'held', 'active', 0, 'Mahasiswa aktif Universitas Indonesia.'),
(8, 3, 11, 20, '2026-04-01', NULL, 'monthly', 10, 1750000, 750000, 'held', 'active', 0, 'Kamar Studio UI.'),
(9, 3, 12, 21, '2026-08-01', NULL, 'monthly', 15, 1200000, 500000, 'held', 'active', 0, 'Kamar Reguler.'),
(10, 4, 15, 22, '2026-02-01', NULL, 'monthly', 8, 1650000, 700000, 'held', 'active', 0, 'Mahasiswa UGM.'),
(11, 4, 17, 23, '2026-07-01', NULL, 'monthly', 18, 1000000, 500000, 'held', 'active', 0, 'Kamar Sakura Hemat.'),
(12, 5, 19, 24, '2026-03-01', NULL, 'monthly', 6, 1400000, 600000, 'held', 'active', 0, 'Mahasiswa ITS.'),
(13, 5, 21, 25, '2026-09-01', NULL, 'monthly', 16, 900000, 400000, 'held', 'active', 0, 'Kamar Keputih Reguler.'),
(14, 6, 23, 26, '2026-04-01', NULL, 'monthly', 9, 1550000, 700000, 'held', 'active', 0, 'Mahasiswa Universitas Brawijaya.'),
(15, 6, 25, 27, '2026-06-01', NULL, 'monthly', 20, 950000, 450000, 'held', 'active', 0, 'Kamar Brawijaya Standar.')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO kos_invites (kos_id, code, role, created_by, expires_at) VALUES
(1, 'DEMO-GRIYA-RESIDENT', 'resident', 2, DATE_ADD(NOW(), INTERVAL 30 DAY)),
(2, 'DEMO-JATINANGOR', 'resident', 3, DATE_ADD(NOW(), INTERVAL 30 DAY)),
(3, 'DEMO-KOST-UI', 'resident', 4, DATE_ADD(NOW(), INTERVAL 30 DAY)),
(4, 'DEMO-SAKURA-UGM', 'resident', 5, DATE_ADD(NOW(), INTERVAL 30 DAY)),
(5, 'DEMO-KEPUTIH-ITS', 'resident', 6, DATE_ADD(NOW(), INTERVAL 30 DAY)),
(6, 'DEMO-BRAWIJAYA', 'resident', 7, DATE_ADD(NOW(), INTERVAL 30 DAY))
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO kos_photos (kos_id, room_type_id, url, sort_order) VALUES
(1, 1, 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80', 1),
(1, 2, 'https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=1200&q=80', 2),
(2, 3, 'https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?auto=format&fit=crop&w=1200&q=80', 1),
(2, 4, 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80', 2),
(3, 5, 'https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=1200&q=80', 1),
(3, 6, 'https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?auto=format&fit=crop&w=1200&q=80', 2),
(4, 7, 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1200&q=80', 1),
(4, 8, 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80', 2),
(5, 9, 'https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?auto=format&fit=crop&w=1200&q=80', 1),
(5, 10, 'https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=1200&q=80', 2),
(6, 11, 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1200&q=80', 1),
(6, 12, 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80', 2)
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO invoices (id, kos_id, tenancy_id, period, amount, due_date, status, paid_at)
SELECT
  t.id * 10 + months.month_offset + 1,
  t.kos_id,
  t.id,
  DATE_SUB(DATE_SUB(CURDATE(), INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY), INTERVAL months.month_offset MONTH),
  t.monthly_price,
  DATE_ADD(DATE_SUB(DATE_SUB(CURDATE(), INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY), INTERVAL months.month_offset MONTH), INTERVAL (t.due_day - 1) DAY),
  CASE
    WHEN months.month_offset > 0 THEN 'paid'
    WHEN MOD(t.id, 4) = 1 THEN 'unpaid'
    WHEN MOD(t.id, 4) = 2 THEN 'pending_verification'
    WHEN MOD(t.id, 4) = 3 THEN 'partial'
    ELSE 'paid'
  END,
  CASE
    WHEN months.month_offset > 0 OR MOD(t.id, 4) IN (0, 3)
      THEN DATE_ADD(DATE_SUB(DATE_SUB(CURDATE(), INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY), INTERVAL months.month_offset MONTH), INTERVAL (t.due_day - 2) DAY)
    ELSE NULL
  END
FROM tenancies t
CROSS JOIN (
  SELECT 0 AS month_offset UNION ALL SELECT 1 UNION ALL SELECT 2
  UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5
) months
WHERE t.status = 'active'
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO payments (id, kos_id, invoice_id, amount, method, status, note, confirmed_by, confirmed_at)
SELECT
  i.id * 10 + 1,
  i.kos_id,
  i.id,
  CASE WHEN i.status = 'partial' THEN GREATEST(1, FLOOR(i.amount / 2)) ELSE i.amount END,
  CASE WHEN MOD(t.id, 2) = 0 THEN 'cash' ELSE 'transfer' END,
  'confirmed',
  CASE WHEN i.status = 'partial' THEN 'Pembayaran sebagian; sisa menunggu penyelesaian.' ELSE 'Pembayaran demo telah dikonfirmasi.' END,
  owner_member.user_id,
  i.paid_at
FROM invoices i
JOIN tenancies t ON t.id = i.tenancy_id AND t.kos_id = i.kos_id
JOIN kos_members owner_member ON owner_member.kos_id = i.kos_id AND owner_member.role = 'owner'
WHERE i.status IN ('paid', 'partial')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO payments (id, kos_id, invoice_id, amount, method, status, note)
SELECT i.id * 10 + 2, i.kos_id, i.id, i.amount, 'transfer', 'pending',
       'Bukti pembayaran demo menunggu verifikasi pengelola.'
FROM invoices i
WHERE i.status = 'pending_verification'
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO payments (id, kos_id, invoice_id, amount, method, status, note, confirmed_by, confirmed_at)
VALUES (113, 1, 11, 500000, 'transfer', 'rejected', 'Bukti transfer tidak sesuai nominal tagihan.', 8, NOW())
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO invoice_adjustments (id, kos_id, invoice_id, type, amount, promised_date, reason, status, requested_by, approved_by, approved_at) VALUES
(1, 1, 11, 'extend', 0, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Meminta tambahan waktu pembayaran sampai minggu depan.', 'pending', 14, NULL, NULL),
(2, 2, 51, 'reduce', 150000, NULL, 'Potongan biaya karena perbaikan fasilitas kamar.', 'approved', 17, 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(3, 3, 71, 'waive', 200000, NULL, 'Permohonan penghapusan sebagian tagihan.', 'rejected', 19, 4, DATE_SUB(NOW(), INTERVAL 1 DAY))
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO tenancy_requests (id, kos_id, tenancy_id, type, requested_months, requested_end_date, proposed_price, status, note, requested_by, decided_by, decided_at) VALUES
(1, 2, 5, 'renew', 6, NULL, NULL, 'pending', 'Mengajukan perpanjangan untuk semester berikutnya.', 17, NULL, NULL),
(2, 1, 1, 'renew', 6, NULL, 1900000, 'approved', 'Perpanjangan disetujui dengan harga baru mulai periode berikutnya.', 14, 2, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 6, 15, 'checkout', NULL, DATE_ADD(CURDATE(), INTERVAL 14 DAY), NULL, 'rejected', 'Pengajuan keluar ditolak sementara karena tanggal belum disepakati.', 27, 7, DATE_SUB(NOW(), INTERVAL 1 DAY))
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO announcements (kos_id, author_id, title, body) VALUES
(1, 2, 'Selamat datang di Griya ITB Dago', 'Silakan membaca tata tertib kos. Hubungi pengelola jika membutuhkan bantuan atau ingin melaporkan fasilitas.'),
(1, 8, 'Jadwal bersih-bersih', 'Area dapur dan ruang tamu dibersihkan bersama setiap Sabtu pukul 09.00.'),
(2, 3, 'Informasi akses gerbang', 'Gerbang utama ditutup pukul 23.00. Hubungi pengelola jika pulang lebih malam.'),
(2, 9, 'Pemeliharaan WiFi', 'WiFi dijadwalkan mengalami pemeliharaan hari Minggu pukul 01.00-03.00.'),
(3, 4, 'Jadwal laundry', 'Laundry kiloan dijemput setiap Senin, Rabu, dan Jumat.'),
(3, 10, 'Penggunaan parkir', 'Mohon parkir sesuai nomor yang telah dibagikan oleh pengelola.'),
(4, 5, 'Tata tertib penghuni', 'Tamu wajib lapor kepada pengelola dan tidak diperkenankan menginap tanpa izin.'),
(4, 11, 'Pembersihan tandon', 'Pembersihan tandon air dilakukan pada akhir pekan ini.'),
(5, 6, 'Jadwal dapur bersama', 'Mohon membersihkan peralatan setelah menggunakan dapur bersama.'),
(5, 12, 'Laundry mingguan', 'Pakaian laundry dikumpulkan di ruang depan setiap Selasa pagi.'),
(6, 7, 'Pengumuman keamanan', 'Pastikan pintu gerbang terkunci kembali saat masuk dan keluar.'),
(6, 13, 'Kebersihan area umum', 'Tempat sampah terpilah berada di sisi ruang komunal.')
SQL);

        DB::unprepared(<<<'SQL'
INSERT INTO reviews (id, kos_id, tenancy_id, rating, comment, is_visible) VALUES
(1, 1, 1, 5, 'Lokasinya strategis dan pengelola responsif.', 1),
(2, 1, 2, 4, 'Kamar nyaman, area belajar cukup tenang.', 1),
(3, 1, 4, 5, 'Selama tinggal, lingkungan kos terasa aman.', 1),
(4, 2, 5, 4, 'Dekat kampus dan banyak pilihan makan.', 1),
(5, 2, 6, 3, 'Harga terjangkau, fasilitas sesuai deskripsi.', 1),
(6, 3, 7, 5, 'Kamar bersih dan akses transportasinya mudah.', 1),
(7, 3, 8, 4, 'Pengelola cepat membantu jika ada kendala.', 1),
(8, 4, 10, 5, 'Lingkungan nyaman untuk belajar.', 1),
(9, 5, 12, 4, 'Dekat kampus dan fasilitas dasar lengkap.', 1),
(10, 6, 14, 5, 'Kos rapi, lokasi dekat banyak kebutuhan harian.', 1),
(11, 6, 15, 4, 'Kamar standar nyaman dan sesuai harga.', 0)
SQL);

        $this->tambahKosBudi();
        $this->variasikanTagihan();
        $this->call(DemoLengkapSeeder::class);
        DB::table('reviews')->whereNull('created_at')->update(['created_at' => now()]);

        DB::table('users')->update(['email_verified_at' => now()]);
    }

    /** 6 kos tambahan untuk Budi (user 2), total 7. */
    private function tambahKosBudi(): void
    {
        $daftar = [
            // nama, kota, kecamatan, jenis, harga, jumlah kamar, terisi
            ['Kos Melati Indah', 'Bandung', 'Coblong', 'putri', 1200000, 8, 6],
            ['Griya Cendana', 'Depok', 'Beji', 'campur', 1500000, 10, 7],
            ['Pondok Mawar', 'Yogyakarta', 'Depok', 'putri', 950000, 6, 5],
            ['Wisma Anggrek', 'Surabaya', 'Sukolilo', 'putra', 1100000, 9, 4],
            ['Kos Kenanga', 'Malang', 'Lowokwaru', 'campur', 900000, 7, 7],
            ['Paviliun Flamboyan', 'Jakarta', 'Tebet', 'putra', 1900000, 12, 9],
        ];
        $password = DB::table('users')->where('id', 2)->value('password_hash');
        $foto = DB::table('kos_photos')->whereNotNull('url')->pluck('url')->all();

        foreach ($daftar as $i => [$nama, $kota, $kecamatan, $jenis, $harga, $jumlah, $terisi]) {
            $kos = DB::table('kos')->insertGetId([
                'name' => $nama, 'slug' => str($nama)->slug(), 'address' => 'Jl. Contoh No. '.($i + 1),
                'city' => $kota, 'district' => $kecamatan, 'gender_type' => $jenis,
                'status' => 'verified', 'is_listed' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('kos_members')->insert(['kos_id' => $kos, 'user_id' => 2, 'role' => 'owner']);
            if ($foto) {
                DB::table('kos_photos')->insert(['kos_id' => $kos, 'url' => $foto[$i % count($foto)]]);
            }
            $tipe = DB::table('room_types')->insertGetId(['kos_id' => $kos, 'name' => 'Standar', 'price_monthly' => $harga]);

            for ($n = 1; $n <= $jumlah; $n++) {
                $kamar = DB::table('rooms')->insertGetId([
                    'kos_id' => $kos, 'room_type_id' => $tipe, 'number' => (string) (100 + $n),
                    'floor' => 1, 'status' => $n <= $terisi ? 'occupied' : 'available',
                ]);
                if ($n > $terisi) {
                    continue;
                }

                // Mulai sewa dibuat beda-beda supaya grafik naik turun.
                $lama = (($n * 5 + $i) % 11) + 1;
                $user = DB::table('users')->insertGetId([
                    'name' => $this->namaPenghuni($kos, $n), 'email' => "penghuni{$kos}.{$n}@kosku.com",
                    'password_hash' => $password, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('kos_members')->insert(['kos_id' => $kos, 'user_id' => $user, 'role' => 'resident']);
                $sewa = DB::table('tenancies')->insertGetId([
                    'kos_id' => $kos, 'room_id' => $kamar, 'user_id' => $user,
                    'start_date' => now()->startOfMonth()->subMonths($lama)->toDateString(),
                    'due_day' => 5, 'monthly_price' => $harga, 'status' => 'active',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                for ($m = $lama; $m >= 0; $m--) {
                    $periode = now()->startOfMonth()->subMonths($m);
                    $lunas = $m > 0 || $n % 3 === 0;
                    $tagihan = DB::table('invoices')->insertGetId([
                        'kos_id' => $kos, 'tenancy_id' => $sewa, 'period' => $periode->toDateString(),
                        'amount' => $harga, 'due_date' => $periode->copy()->addDays(4)->toDateString(),
                        'status' => $lunas ? 'paid' : 'unpaid',
                        'paid_at' => $lunas ? $periode->copy()->addDays(3) : null,
                    ]);
                    if ($lunas) {
                        DB::table('payments')->insert([
                            'kos_id' => $kos, 'invoice_id' => $tagihan, 'amount' => $harga,
                            'method' => 'transfer', 'status' => 'confirmed',
                            'confirmed_by' => 2, 'confirmed_at' => $periode->copy()->addDays(3),
                        ]);
                    }
                }
            }
        }
    }

    /** Tambah biaya listrik/air yang berubah tiap bulan dan sebagian bayar separuh. */
    private function variasikanTagihan(): void
    {
        $tambahan = [0, 450000, 100000, 600000, 200000, 350000, 50000, 500000, 150000, 400000, 0, 250000];

        foreach (DB::table('invoices')->where('status', 'paid')->get() as $tagihan) {
            $bulan = (int) substr($tagihan->period, 5, 2) - 1;
            $total = $tagihan->amount + $tambahan[$bulan];
            $separuh = ($tagihan->id + $bulan) % (2 + $bulan % 4) === 0;

            DB::table('invoices')->where('id', $tagihan->id)->update([
                'amount' => $total, 'status' => $separuh ? 'partial' : 'paid',
            ]);
            DB::table('payments')->where('invoice_id', $tagihan->id)->where('status', 'confirmed')
                ->update(['amount' => $separuh ? intdiv($total, 2) : $total]);
        }
    }

    private function namaPenghuni(int $kos, int $n): string
    {
        $depan = ['Andi', 'Budi', 'Citra', 'Dewi', 'Eka', 'Fajar', 'Gita', 'Hendra', 'Intan', 'Joko', 'Kirana', 'Lukman', 'Maya', 'Nanda', 'Oki', 'Putri', 'Rizky', 'Sari', 'Taufik', 'Wulan'];
        $belakang = ['Pratama', 'Saputra', 'Lestari', 'Wijaya', 'Permata', 'Nugroho', 'Ramadhan', 'Maharani', 'Setiawan', 'Anggraini', 'Hidayat', 'Kusuma', 'Utami'];
        $i = $kos * 31 + $n;

        return $depan[$i % count($depan)].' '.$belakang[($i * 7 + intdiv($i, 20)) % count($belakang)];
    }
}
