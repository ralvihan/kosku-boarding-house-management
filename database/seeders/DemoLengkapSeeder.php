<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Melengkapi data demo supaya tiap halaman terisi (minimal 10 baris).
 * Tidak menambah akun: semua memakai user yang sudah dibuat DatabaseSeeder.
 * Dipanggil otomatis oleh: php artisan migrate:fresh --seed
 */
class DemoLengkapSeeder extends Seeder
{
    /** PNG 1x1 untuk bukti bayar contoh. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    private const BUKTI = 'd0d0d0d0d0d0d0d0d0d0d0d0d0d0d0d0.png';

    private const ADMIN = 1;

    /** @var array<int, int> akun penghuni hasil generate, dipakai ulang lintas kos */
    private array $pool = [];

    public function run(): void
    {
        Storage::disk('local')->put('payment-proofs/'.self::BUKTI, base64_decode(self::PNG));
        Storage::disk('local')->put('promotion-proofs/'.self::BUKTI, base64_decode(self::PNG));

        $this->kampus();
        $this->pool = DB::table('users')->where('email', 'like', 'penghuni%@kosku.com')->orderBy('id')->pluck('id')->all();

        $daftarKos = DB::table('kos')->where('status', 'verified')->orderBy('id')->get(['id', 'name']);
        foreach ($daftarKos as $urut => $kos) {
            $id = (int) $kos->id;
            $this->kamarDanPenghuni($id, $urut);
            $this->tagihan($id);
            $this->pengajuan($id);
            $this->keringanan($id);
            $this->undangan($id);
            $this->pengumuman($id);
            $this->obrolan($id);
            $this->ulasan($id);
        }

        $this->pengajuanKos();
        $this->promosi($daftarKos->pluck('id')->all());
        $this->notifikasi();
        $this->ditangguhkan();
        $this->sebarTanggalKos();
        $this->jatuhTempoDekat();
        $this->tayanganPromosi();
        $this->kalender();
    }

    /** Kos yang ditangguhkan, milik akun yang sudah ada. */
    private function ditangguhkan(): void
    {
        foreach (['Anyelir', 'Flamboyan', 'Kemuning'] as $i => $n) {
            $id = DB::table('kos')->insertGetId([
                'name' => "Kos {$n}", 'slug' => str("Kos {$n}")->slug(), 'description' => 'Contoh kos yang ditangguhkan.',
                'address' => 'Jl. Contoh No. '.($i + 1), 'city' => ['Depok', 'Bandung', 'Malang'][$i], 'district' => 'Kota',
                'latitude' => -6.4 - $i / 100, 'longitude' => 106.8 + $i / 100, 'gender_type' => 'campur',
                'contact_phone' => '081200000099', 'status' => 'suspended', 'is_listed' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('kos_members')->insert(['kos_id' => $id, 'user_id' => 2, 'role' => 'owner', 'created_at' => now()]);
            // Isi datanya juga, supaya tidak kosong saat diaktifkan lagi.
            $this->kamarDanPenghuni($id, 20 + $i);
            $this->tagihan($id);
            $this->pengumuman($id);
        }
    }

    /** Tanggal daftar disebar 6 bulan supaya grafik admin berbentuk. */
    private function sebarTanggalKos(): void
    {
        foreach (DB::table('kos')->orderBy('id')->pluck('id') as $i => $id) {
            DB::table('kos')->where('id', $id)->update(['created_at' => now()->subMonthsNoOverflow([0, 0, 1, 1, 2, 3, 4, 5][$i % 8])]);
        }
    }

    /** Jatuh tempo H-7, H-3, hari H, dan H+1 untuk mencoba pengingat. */
    private function jatuhTempoDekat(): void
    {
        $ids = DB::table('invoices')->whereIn('status', ['unpaid', 'partial'])
            ->where('period', now()->startOfMonth()->toDateString())->orderBy('id')->pluck('id');
        foreach ($ids as $i => $id) {
            DB::table('invoices')->where('id', $id)->update(['due_date' => now()->addDays([7, 3, 0, -1][$i % 4])->toDateString()]);
        }
    }

    /** Promosi yang sedang jalan: 20 hari tayang dengan angka harian. */
    private function tayanganPromosi(): void
    {
        foreach (DB::table('kos_promotions')->where('status', 'approved')->where('expires_at', '>', now())->pluck('id') as $id) {
            DB::table('kos_promotions')->where('id', $id)->update(['starts_at' => now()->subDays(20), 'expires_at' => now()->addDays(10)]);
            $kejadian = [];
            for ($hari = 0; $hari <= 20; $hari++) {
                for ($e = 0; $e < 4 + ($hari * 7 + $id) % 9; $e++) {
                    $kejadian[] = ['promotion_id' => $id, 'event_type' => $e % 4 === 0 ? 'click' : 'view', 'occurred_at' => now()->subDays($hari)];
                }
            }
            DB::table('kos_promotion_events')->insert($kejadian);
        }
    }

    /** Acara pribadi untuk setiap akun. */
    private function kalender(): void
    {
        $acara = [
            [-2, 'Bayar listrik', '09:00', 'Token listrik bulanan.'],
            [0, 'Cek kamar', '10:00', 'Periksa keran dan lampu.'],
            [1, 'Kerja bakti', '07:00', 'Bersihkan halaman dan dapur bersama, bawa alat masing-masing.'],
            [3, 'Servis AC', '13:00', null],
            [9, 'Rapat penghuni', '19:30', 'Bahas aturan tamu dan parkir motor.'],
        ];
        $baris = [];
        foreach (DB::table('users')->pluck('id') as $user) {
            foreach ($acara as [$geser, $judul, $jam, $catatan]) {
                $baris[] = ['user_id' => $user, 'title' => $judul, 'date' => now()->addDays($geser)->toDateString(), 'time' => $jam, 'note' => $catatan];
            }
        }
        foreach (array_chunk($baris, 500) as $potong) {
            DB::table('calendar_events')->insert($potong);
        }
    }

    private function pemilik(int $kos): int
    {
        return (int) DB::table('kos_members')->where('kos_id', $kos)->where('role', 'owner')->value('user_id');
    }

    private function pengelola(int $kos): int
    {
        return (int) (DB::table('kos_members')->where('kos_id', $kos)->where('role', 'manager')->value('user_id') ?? $this->pemilik($kos));
    }

    private function sewaAktif(int $kos)
    {
        return DB::table('tenancies as t')->join('rooms as r', 'r.id', '=', 't.room_id')
            ->where('t.kos_id', $kos)->where('t.status', 'active')->orderBy('t.id')
            ->get(['t.*', 'r.number', 'r.room_type_id']);
    }

    private function kampus(): void
    {
        foreach ([
            ['Universitas Diponegoro', 'Semarang', -7.0490, 110.4380],
            ['Universitas Airlangga', 'Surabaya', -7.2700, 112.7840],
            ['Universitas Telkom', 'Bandung', -6.9730, 107.6300],
            ['Universitas Sebelas Maret', 'Surakarta', -7.5580, 110.8570],
        ] as [$nama, $kota, $lat, $lng]) {
            DB::table('campuses')->insertOrIgnore(['name' => $nama, 'city' => $kota, 'latitude' => $lat, 'longitude' => $lng]);
        }
    }

    /** 10 tipe kamar, 10 kamar terisi, sisanya kosong/perbaikan, dan 10 sewa selesai. */
    private function kamarDanPenghuni(int $kos, int $urut): void
    {
        $dasar = (int) (DB::table('room_types')->where('kos_id', $kos)->min('price_monthly') ?? 1000000);
        $nama = ['Ekonomi', 'Standar Plus', 'Superior', 'Deluxe Balkon', 'Studio', 'Premium Plus', 'Executive', 'Suite', 'Loteng', 'Keluarga'];
        for ($i = 0; DB::table('room_types')->where('kos_id', $kos)->count() < 10; $i++) {
            DB::table('room_types')->insert([
                'kos_id' => $kos, 'name' => $nama[$i], 'price_monthly' => $dasar + ($i + 1) * 100000,
                'size_m2' => 9 + $i, 'description' => "Tipe {$nama[$i]} dengan kasur, lemari, dan meja belajar.",
            ]);
        }
        $tipe = DB::table('room_types')->where('kos_id', $kos)->orderBy('id')->get(['id', 'price_monthly']);

        $nomor = 301;
        $kamarBaru = function (string $status, int $i) use ($kos, $tipe, &$nomor): int {
            return DB::table('rooms')->insertGetId([
                'kos_id' => $kos, 'room_type_id' => $tipe[$i % $tipe->count()]->id,
                'number' => (string) $nomor++, 'floor' => 3, 'status' => $status,
            ]);
        };

        // Penghuni aktif sampai minimal 10.
        $anggota = DB::table('kos_members')->where('kos_id', $kos)->pluck('user_id')->flip();
        $kandidat = array_values(array_filter($this->pool, fn ($u) => ! isset($anggota[$u])));
        $kurang = max(0, 10 - DB::table('tenancies')->where('kos_id', $kos)->where('status', 'active')->count());
        for ($i = 0; $i < $kurang; $i++) {
            $user = $kandidat[($urut * 7 + $i) % count($kandidat)];
            $kamar = $kamarBaru('occupied', $i);
            $harga = (int) DB::table('rooms as r')->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')->where('r.id', $kamar)->value('rt.price_monthly');
            DB::table('kos_members')->insert(['kos_id' => $kos, 'user_id' => $user, 'role' => 'resident', 'created_at' => now()]);
            DB::table('tenancies')->insert([
                'kos_id' => $kos, 'room_id' => $kamar, 'user_id' => $user,
                'start_date' => now()->startOfMonth()->subMonths(11)->toDateString(),
                'due_day' => 5, 'monthly_price' => $harga, 'deposit_amount' => 500000, 'deposit_status' => 'held',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Riwayat 12 bulan untuk semua sewa aktif; 4 di antaranya kontrak (bisa diperpanjang).
        foreach ($this->sewaAktif($kos) as $i => $sewa) {
            $ubah = ['start_date' => now()->startOfMonth()->subMonths(11)->toDateString(), 'updated_at' => now()];
            if ($i < 4) {
                $ubah['lease_type'] = 'fixed';
                $ubah['end_date'] = now()->addDays(20 + $i * 45)->toDateString();
            }
            DB::table('tenancies')->where('id', $sewa->id)->update($ubah);
        }

        for ($i = 0; DB::table('rooms')->where('kos_id', $kos)->where('status', 'available')->count() < 6; $i++) {
            $kamarBaru('available', $i + 3);
        }
        $kamarBaru('maintenance', 1);
        $kamarBaru('maintenance', 2);

        // Sewa yang sudah selesai.
        $kosong = DB::table('rooms')->where('kos_id', $kos)->where('status', 'available')->pluck('id')->all();
        for ($i = 0; $i < 10; $i++) {
            $mulai = now()->startOfMonth()->subMonths(24 - $i);
            DB::table('tenancies')->insert([
                'kos_id' => $kos, 'room_id' => $kosong[$i % count($kosong)],
                'user_id' => $this->pool[($urut * 5 + $i + 20) % count($this->pool)],
                'start_date' => $mulai->toDateString(), 'end_date' => $mulai->copy()->addMonths(6)->toDateString(),
                'lease_type' => 'fixed', 'monthly_price' => $dasar, 'deposit_amount' => 500000,
                'deposit_status' => $i % 4 === 0 ? 'forfeited' : 'refunded', 'status' => 'ended',
                'notes' => 'Masa sewa selesai.', 'created_at' => $mulai, 'updated_at' => now(),
            ]);
        }
    }

    /** Tagihan 12 bulan + pembayaran, termasuk yang menunggu konfirmasi dan ditolak. */
    private function tagihan(int $kos): void
    {
        $pemilik = $this->pemilik($kos);
        $bayar = function (int $tagihan, int $jumlah, string $status, $waktu, ?string $catatan, int $i) use ($kos, $pemilik): void {
            $transfer = $status !== 'confirmed' || $i % 3 !== 0;
            DB::table('payments')->insert([
                'kos_id' => $kos, 'invoice_id' => $tagihan, 'amount' => max(1, $jumlah),
                'method' => $transfer ? 'transfer' : 'cash', 'proof_url' => $transfer ? self::BUKTI : null,
                'status' => $status, 'note' => $catatan,
                'confirmed_by' => $status === 'pending' ? null : $pemilik,
                'confirmed_at' => $status === 'pending' ? null : $waktu, 'created_at' => $waktu,
            ]);
        };

        foreach ($this->sewaAktif($kos) as $i => $sewa) {
            for ($m = 11; $m >= 0; $m--) {
                $periode = now()->startOfMonth()->subMonths($m);
                if (DB::table('invoices')->where('tenancy_id', $sewa->id)->where('period', $periode->toDateString())->exists()) {
                    continue;
                }
                $status = $m > 0 ? 'paid' : ['unpaid', 'pending_verification', 'partial', 'paid'][$i % 4];
                $jumlah = (int) $sewa->monthly_price;
                $waktu = $m > 0 ? $periode->copy()->addDays(3) : now();
                $tagihan = DB::table('invoices')->insertGetId([
                    'kos_id' => $kos, 'tenancy_id' => $sewa->id, 'period' => $periode->toDateString(),
                    'amount' => $jumlah, 'due_date' => $periode->copy()->addDays($sewa->due_day - 1)->toDateString(),
                    'status' => $status, 'paid_at' => $status === 'paid' ? $waktu : null, 'created_at' => $periode,
                ]);
                if ($status === 'paid') {
                    $bayar($tagihan, $jumlah, 'confirmed', $waktu, null, $i + $m);
                } elseif ($status === 'partial') {
                    $bayar($tagihan, intdiv($jumlah, 2), 'confirmed', $waktu, 'Bayar sebagian.', $i);
                } elseif ($status === 'pending_verification') {
                    $bayar($tagihan, $jumlah, 'pending', $waktu, 'Menunggu verifikasi pengelola.', $i);
                }
            }
        }

        // Pastikan ada minimal 10 pembayaran menunggu (bayar tagihan lama yang belum lunas) dan beberapa ditolak.
        $belum = DB::table('invoices')->where('kos_id', $kos)->whereIn('status', ['unpaid', 'partial'])->orderByDesc('period')->limit(20)->get();
        $menunggu = DB::table('payments')->where('kos_id', $kos)->where('status', 'pending')->count();
        foreach ($belum as $i => $t) {
            $sudah = (int) DB::table('payments')->where('invoice_id', $t->id)->where('status', 'confirmed')->sum('amount');
            if ($menunggu < 10 && $t->amount > $sudah) {
                $bayar($t->id, $t->amount - $sudah, 'pending', now()->subHours($i + 1), 'Bukti transfer sudah dikirim.', $i);
                DB::table('invoices')->where('id', $t->id)->update(['status' => 'pending_verification']);
                $menunggu++;
            } else {
                $bayar($t->id, $t->amount - $sudah, 'rejected', now()->subDays($i + 1), 'Nominal transfer tidak sesuai.', $i);
            }
        }
        foreach (DB::table('invoices')->where('kos_id', $kos)->where('status', 'paid')->orderByDesc('id')->limit(10)->get() as $i => $t) {
            $bayar($t->id, $t->amount, 'rejected', now()->subDays($i + 2), 'Bukti buram, mohon kirim ulang.', $i);
        }
    }

    /** 10 pengajuan menunggu + 10 riwayat (perpanjang, pindah, keluar). */
    private function pengajuan(int $kos): void
    {
        $pemilik = $this->pemilik($kos);
        $sewa = $this->sewaAktif($kos)->take(10)->values();
        $kosong = DB::table('rooms')->where('kos_id', $kos)->where('status', 'available')->get(['id', 'number', 'room_type_id'])->values();
        DB::table('tenancy_requests')->where('kos_id', $kos)->where('status', 'pending')->delete();

        foreach ($sewa as $i => $s) {
            foreach (['pending', $i % 3 === 0 ? 'rejected' : 'approved'] as $status) {
                $lalu = $status !== 'pending';
                $jenis = $s->lease_type === 'fixed' ? 'renew' : ($i % 2 === 0 ? 'move' : 'checkout');
                $tujuan = $kosong[$i % $kosong->count()];
                DB::table('tenancy_requests')->insert([
                    'kos_id' => $kos, 'tenancy_id' => $s->id, 'type' => $jenis,
                    'requested_months' => $jenis === 'renew' ? [3, 6, 12][$i % 3] : null,
                    'requested_end_date' => $jenis === 'checkout' ? now()->addDays(14 + $i)->toDateString() : null,
                    'target_room_type_id' => $jenis === 'move' ? $tujuan->room_type_id : null,
                    'target_room_id' => $jenis === 'move' ? $tujuan->id : null,
                    'from_room_number' => $jenis === 'move' && $lalu ? $s->number : null,
                    'to_room_number' => $jenis === 'move' && $lalu ? $tujuan->number : null,
                    'status' => $status, 'requested_by' => $s->user_id,
                    'note' => $status === 'rejected' ? 'Belum bisa disetujui untuk saat ini.' : null,
                    'decided_by' => $lalu ? $pemilik : null,
                    'decided_at' => $lalu ? now()->subDays($i * 4 + 3) : null,
                    'created_at' => $lalu ? now()->subDays($i * 4 + 5) : now()->subHours($i * 5 + 1),
                ]);
            }
        }
    }

    /** Keringanan: 10 menunggu keputusan pemilik + 12 riwayat. */
    private function keringanan(int $kos): void
    {
        $pemilik = $this->pemilik($kos);
        $alasan = ['Kiriman orang tua terlambat.', 'AC kamar sempat rusak seminggu.', 'Gaji magang belum cair.', 'Air sempat mati beberapa hari.', 'Ada biaya kuliah mendadak.'];
        $tambah = function (object $t, string $jenis, string $status, int $i) use ($kos, $pemilik, $alasan): void {
            $peminta = DB::table('tenancies')->where('id', $t->tenancy_id)->value('user_id');
            DB::table('invoice_adjustments')->insert([
                'kos_id' => $kos, 'invoice_id' => $t->id, 'type' => $jenis,
                'amount' => $jenis === 'extend' ? 0 : 50000 * ($i % 4 + 1),
                'promised_date' => $jenis === 'extend' ? now()->addDays(7 + $i)->toDateString() : null,
                'reason' => $alasan[$i % count($alasan)], 'status' => $status, 'requested_by' => $peminta,
                'approved_by' => $status === 'pending' ? null : $pemilik,
                'approved_at' => $status === 'pending' ? null : now()->subDays($i + 1),
                'created_at' => $status === 'pending' ? now()->subHours($i * 3 + 2) : now()->subDays($i + 2),
            ]);
        };

        $terbuka = DB::table('invoices')->where('kos_id', $kos)->whereIn('status', ['unpaid', 'partial', 'pending_verification'])
            ->whereNotIn('id', DB::table('invoice_adjustments')->where('status', 'pending')->select('invoice_id'))
            ->orderByDesc('period')->limit(10)->get();
        foreach ($terbuka as $i => $t) {
            $tambah($t, $i % 2 === 0 ? 'extend' : 'reduce', 'pending', $i);
        }

        $lama = DB::table('invoices')->where('kos_id', $kos)->where('status', 'paid')->orderByDesc('period')->orderBy('id')->limit(12)->get();
        foreach ($lama as $i => $t) {
            $tambah($t, ['extend', 'reduce', 'waive'][$i % 3], $i % 4 === 0 ? 'rejected' : 'approved', $i);
        }
    }

    /** Undangan penghuni: 3 sudah diisi (muncul di Persetujuan) + 10 terkirim. */
    private function undangan(int $kos): void
    {
        $pembuat = $this->pengelola($kos);
        $anggota = DB::table('kos_members')->where('kos_id', $kos)->select('user_id');
        $calon = DB::table('users')->whereIn('id', $this->pool)->whereNotIn('id', $anggota)->orderByDesc('id')->limit(13)->get(['email', 'phone']);
        $kamar = DB::table('rooms')->where('kos_id', $kos)->where('status', 'available')->pluck('id')->all();

        foreach ($calon as $i => $u) {
            $isi = $i < 3;
            DB::table('kos_resident_invites')->insert([
                'kos_id' => $kos, 'email' => $u->email, 'token_hash' => hash('sha256', "demo-{$kos}-{$i}"),
                'room_id' => $kamar[$i % count($kamar)], 'status' => $isi ? 'submitted' : 'sent',
                'start_date' => $isi ? now()->addDays(5 + $i)->toDateString() : null,
                'billing_cycle' => $isi ? 'monthly' : null, 'lease_type' => $isi ? ($i === 1 ? 'fixed' : 'monthly') : null,
                'months' => $isi && $i === 1 ? 6 : null, 'phone' => $isi ? '08129900'.str_pad((string) ($kos * 10 + $i), 4, '0', STR_PAD_LEFT) : null,
                'note' => $isi ? 'Saya mahasiswa, ingin mulai menempati awal bulan.' : null,
                'created_by' => $pembuat, 'expires_at' => now()->addHour(), 'created_at' => now()->subHours($i + 1),
            ]);
        }
        for ($i = 0; $i < 10; $i++) {
            DB::table('kos_invites')->insert([
                'kos_id' => $kos, 'code' => "DEMO-{$kos}-MGR-{$i}", 'role' => $i % 2 ? 'manager' : 'resident',
                'created_by' => $this->pemilik($kos), 'expires_at' => now()->addDays(7 - $i % 5), 'created_at' => now()->subDays($i),
            ]);
        }
    }

    private function pengumuman(int $kos): void
    {
        $isi = [
            ['Pemadaman listrik', 'PLN menjadwalkan pemadaman hari Kamis pukul 09.00-12.00.'],
            ['Iuran kebersihan', 'Iuran kebersihan bulan ini dikumpulkan paling lambat tanggal 10.'],
            ['Servis AC berkala', 'Teknisi AC datang hari Sabtu. Mohon kamar bisa diakses.'],
            ['Aturan tamu', 'Tamu hanya boleh berkunjung sampai pukul 21.00.'],
            ['Perbaikan pompa air', 'Air akan mati sekitar dua jam pada Minggu pagi.'],
            ['Parkir motor', 'Kunci ganda motor dan parkir rapi di area yang disediakan.'],
            ['Fogging nyamuk', 'Fogging dilakukan Jumat sore. Tutup makanan dan jendela.'],
            ['Paket kiriman', 'Paket disimpan di meja depan, ambil di hari yang sama.'],
            ['Ganti password WiFi', 'Password WiFi baru akan dibagikan lewat obrolan.'],
            ['Libur akhir tahun', 'Penghuni yang pulang kampung mohon lapor ke pengelola.'],
        ];
        foreach ($isi as $i => [$judul, $teks]) {
            $id = DB::table('announcements')->insertGetId([
                'kos_id' => $kos, 'author_id' => $i % 2 ? $this->pengelola($kos) : $this->pemilik($kos),
                'title' => $judul, 'body' => $teks, 'created_at' => now()->subDays($i * 3 + 1),
            ]);
            if ($i < 3) {
                DB::table('announcement_edits')->insert([
                    'announcement_id' => $id, 'editor_id' => $this->pemilik($kos),
                    'previous_title' => $judul.' (draf)', 'previous_body' => $teks, 'edited_at' => now()->subDays($i * 3),
                ]);
            }
        }
    }

    private function obrolan(int $kos): void
    {
        $penghuni = $this->sewaAktif($kos)->pluck('user_id')->values();
        $pasangan = [
            ['Kak, air di lantai 2 agak kecil ya?', 'Iya, pompanya lagi dicek. Sore ini normal lagi.'],
            ['WiFi lantai atas putus-putus, Kak.', 'Sudah saya restart router-nya, coba lagi ya.'],
            ['Laundry bisa dijemput hari ini?', 'Bisa, taruh di ruang depan sebelum jam 10.'],
            ['Saya pulang agak malam, gerbang dikunci jam berapa?', 'Jam 23.00. Kabari saja kalau telat.'],
            ['Bukti transfer sudah saya kirim ya.', 'Siap, nanti saya cek dan konfirmasi.'],
            ['Boleh pinjam tangga buat ganti lampu?', 'Boleh, ada di gudang dekat dapur.'],
            ['Ada paket atas nama saya?', 'Ada, sudah saya simpan di meja depan.'],
            ['Kapan AC diservis lagi?', 'Sabtu pagi teknisinya datang.'],
            ['Keran kamar mandi saya bocor.', 'Besok tukang datang jam 9.'],
            ['Terima kasih, lampunya sudah diganti.', 'Sama-sama!'],
        ];
        foreach ($pasangan as $i => [$tanya, $jawab]) {
            $waktu = now()->subHours((10 - $i) * 9);
            DB::table('chat_messages')->insert([
                ['kos_id' => $kos, 'sender_id' => $penghuni[$i % $penghuni->count()], 'body' => $tanya, 'created_at' => $waktu],
                ['kos_id' => $kos, 'sender_id' => $i % 3 === 0 ? $this->pemilik($kos) : $this->pengelola($kos), 'body' => $jawab, 'created_at' => $waktu->copy()->addMinutes(12)],
            ]);
        }
    }

    private function ulasan(int $kos): void
    {
        $komentar = ['Kamar bersih dan pengelola ramah.', 'WiFi kencang, cocok buat kuliah.', 'Air lancar, lokasi strategis.', 'Agak ramai di malam minggu.', 'Harga sesuai fasilitas.', 'Parkiran luas dan aman.'];
        $sewa = DB::table('tenancies')->where('kos_id', $kos)->where('status', '!=', 'pending')
            ->whereNotIn('id', DB::table('reviews')->select('tenancy_id'))->orderBy('id')->limit(12)->pluck('id');
        foreach ($sewa as $i => $id) {
            DB::table('reviews')->insert([
                'kos_id' => $kos, 'tenancy_id' => $id, 'rating' => [5, 4, 5, 3, 4, 5][$i % 6],
                'comment' => $komentar[$i % 6], 'is_visible' => true, 'author_hidden' => $i % 2 === 0,
                'owner_reply' => $i % 3 === 0 ? 'Terima kasih ulasannya, kami terus perbaiki layanan.' : null,
                'owner_reply_at' => $i % 3 === 0 ? now()->subDays($i) : null,
                'created_at' => now()->subDays($i * 6 + 2),
            ]);
        }
        $penyuka = $this->sewaAktif($kos)->pluck('user_id')->take(5);
        foreach (DB::table('reviews')->where('kos_id', $kos)->limit(10)->pluck('id') as $i => $ulasan) {
            foreach ($penyuka->take($i % 5 + 1) as $user) {
                DB::table('review_likes')->insertOrIgnore(['review_id' => $ulasan, 'user_id' => $user, 'created_at' => now()]);
            }
        }
    }

    /** Antrean verifikasi admin, riwayat persetujuan, dan banding. Sebagian besar atas nama Budi. */
    private function pengajuanKos(): void
    {
        $buat = function (string $nama, int $pemohon, string $status, int $i, ?int $kosId = null): int {
            $disetujui = $status === 'approved';
            $kosId ??= DB::table('kos')->insertGetId([
                'name' => $nama, 'slug' => str($nama)->slug(), 'description' => 'Pengajuan contoh untuk ditinjau admin.',
                'address' => 'Jl. Pengajuan No. '.($i + 1), 'city' => ['Bandung', 'Depok', 'Malang', 'Surabaya'][$i % 4],
                'district' => 'Kota', 'latitude' => -6.9 - $i / 100, 'longitude' => 107.6 + $i / 100,
                'gender_type' => ['putra', 'putri', 'campur'][$i % 3], 'contact_phone' => '0812000000'.str_pad((string) $pemohon, 2, '0', STR_PAD_LEFT),
                'status' => $status, 'is_listed' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('kos_registration_requests')->insertGetId([
                'kos_id' => $kosId, 'applicant_id' => $pemohon, 'status' => $status === 'verified' ? 'approved' : $status,
                'review_note' => $status === 'rejected' ? 'Lampirkan bukti kepemilikan dan titik lokasi yang jelas.' : ($disetujui ? 'Data sudah diverifikasi.' : null),
                'reviewed_by' => $status === 'pending' ? null : self::ADMIN,
                'reviewed_at' => $status === 'pending' ? null : now()->subDays($i + 1),
                'created_at' => now()->subDays($i + 4),
            ]);
        };

        $tanpaPengajuan = DB::table('kos as k')->join('kos_members as m', fn ($j) => $j->on('m.kos_id', '=', 'k.id')->where('m.role', 'owner'))
            ->whereNotIn('k.id', DB::table('kos_registration_requests')->select('kos_id'))->get(['k.id', 'k.name', 'm.user_id']);
        foreach ($tanpaPengajuan as $i => $k) {
            $buat($k->name, (int) $k->user_id, 'approved', $i + 20, (int) $k->id);
        }

        $pemohon = [2, 2, 2, 2, 2, 2, 29, 30, 3, 4, 5, 6];
        $nama = ['Seroja', 'Teratai', 'Cempaka', 'Dahlia', 'Bougenville', 'Kamboja', 'Wijaya Kusuma', 'Sedap Malam', 'Alamanda', 'Asoka', 'Lavender', 'Tulip'];
        foreach ($nama as $i => $n) {
            $buat("Kos {$n}", $pemohon[$i], 'pending', $i);
        }

        foreach ($nama as $i => $n) {
            $id = $buat("Wisma {$n}", $pemohon[$i], 'rejected', $i);
            $pesan = [
                [$pemohon[$i], false, 'Mohon dicek ulang, dokumennya sudah saya lengkapi.'],
                [self::ADMIN, true, 'Foto bukti kepemilikan masih buram, mohon diperjelas.'],
                [$pemohon[$i], false, 'Baik, saya siapkan foto yang baru.'],
            ];
            foreach (array_slice($pesan, 0, $i % 3 + 1) as $j => [$pengirim, $admin, $teks]) {
                DB::table('kos_appeal_messages')->insert([
                    'request_id' => $id, 'sender_id' => $pengirim, 'is_admin' => $admin, 'kind' => 'message',
                    'body' => $teks, 'created_at' => now()->subHours(48 - $j * 5),
                ]);
            }
        }
    }

    /** @param  array<int, int>  $daftarKos */
    private function promosi(array $daftarKos): void
    {
        DB::table('kos_promotion_settings')->updateOrInsert(['id' => 1], [
            'price' => 50000, 'duration_days' => 30,
            'payment_instructions' => 'Transfer ke rekening demo KosKu, lalu unggah bukti pembayaran.', 'updated_at' => now(),
        ]);

        foreach ([['Pilihan KosKu Mingguan', 20000, 7], ['Pilihan KosKu Bulanan', 50000, 30]] as [$judul, $harga, $hari]) {
            DB::table('kos_promotion_packages')->insert([
                'title' => $judul, 'description' => 'Kos tampil sebagai iklan di halaman utama.',
                'price' => $harga, 'duration_days' => $hari, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (array_values($daftarKos) as $urut => $kos) {
            $pemilik = $this->pemilik((int) $kos);
            $status = ['pending'];
            for ($i = 0; $i < 10; $i++) {
                // Kos dengan promosi aktif tidak boleh punya antrean (aturan aplikasi).
                $status[] = $i % 3 === 0 ? 'rejected' : 'approved';
            }
            // Griya Cendana sengaja tanpa promosi aktif/menunggu supaya alur promosinya bisa dites.
            $uji = DB::table('kos')->where('id', $kos)->value('name') === 'Griya Cendana';
            $aktif = ! $uji && $urut % 6 === 1;
            if ($aktif) {
                $status[0] = 'active';
            }

            foreach ($status as $i => $s) {
                if ($uji && $i < 2) {
                    continue;
                }
                $dibuat = $i === 0 ? now()->subDays($urut % 6) : now()->subDays($i * 32);
                $setuju = in_array($s, ['approved', 'active'], true);
                $mulai = $setuju ? $dibuat->copy()->addHours(3) : null;
                $id = DB::table('kos_promotions')->insertGetId([
                    'kos_id' => $kos, 'owner_id' => $pemilik, 'amount' => 50000, 'duration_days' => 30,
                    'proof_file' => self::BUKTI, 'status' => $s === 'active' ? 'approved' : $s,
                    'admin_note' => $s === 'rejected' ? 'Nominal transfer tidak sesuai.' : null,
                    'decided_by' => $s === 'pending' ? null : self::ADMIN, 'created_at' => $dibuat,
                    'decided_at' => $s === 'pending' ? null : $dibuat->copy()->addHours(3),
                    'starts_at' => $mulai, 'expires_at' => $mulai?->copy()->addDays(30),
                ]);
                if (! $setuju) {
                    continue;
                }
                $kejadian = [];
                for ($e = 0; $e < ($s === 'active' ? 60 : 12); $e++) {
                    $kejadian[] = [
                        'promotion_id' => $id, 'event_type' => $e % 4 === 0 ? 'click' : 'view',
                        'occurred_at' => $s === 'active' ? now()->subDays($e % 7)->subMinutes($e) : $mulai->copy()->addDays($e % 28),
                    ];
                }
                DB::table('kos_promotion_events')->insert($kejadian);
            }
            if ($aktif) {
                DB::table('kos')->where('id', $kos)->update(['is_featured' => true]);
            }
        }
    }

    /** 15 notifikasi untuk setiap akun, isinya mengikuti perannya. */
    private function notifikasi(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        $peran = DB::table('kos_members')->orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'manager' THEN 1 ELSE 2 END")
            ->orderBy('kos_id')->get()->groupBy('user_id');
        $kos = DB::table('kos')->pluck('name', 'id');

        foreach (DB::table('users')->get(['id', 'is_super_admin']) as $user) {
            $anggota = $peran->get($user->id);
            $baris = [];
            for ($i = 0; $i < 15; $i++) {
                if ($user->is_super_admin) {
                    $kosId = null;
                    [$jenis, $judul, $isi, $link] = [
                        ['request', 'Pengajuan kos baru', 'Ada kos baru menunggu verifikasi.', '/admin/kos-requests'],
                        ['payment', 'Pembayaran promosi masuk', 'Bukti Pilihan KosKu menunggu verifikasi.', '/admin/promotions'],
                        ['request', 'Banding pengajuan kos', 'Pemohon mengirim pesan banding.', '/admin/kos-requests'],
                    ][$i % 3];
                } elseif (! $anggota) {
                    $kosId = null;
                    [$jenis, $judul, $isi, $link] = [
                        ['request', 'Pengajuan kos diterima', 'Pengajuan kamu sedang ditinjau admin.', '/approval-history'],
                        ['request', 'Balasan banding', 'Admin membalas banding kamu.', '/approval-history'],
                    ][$i % 2];
                } else {
                    // Kos utama dapat porsi terbanyak.
                    $m = $anggota[$i < 10 ? 0 : $i % $anggota->count()];
                    $kosId = $m->kos_id;
                    $nama = $kos[$kosId];
                    $url = "/kos/{$kosId}";
                    $sewa = DB::table('kos_resident_invites as v')->join('rooms as r', 'r.id', '=', 'v.room_id')
                        ->where('v.kos_id', $kosId)->where('v.status', 'submitted')->orderByDesc('v.id')->first(['v.id', 'v.email', 'r.number']);
                    $bayar = DB::table('payments as p')->join('invoices as n', 'n.id', '=', 'p.invoice_id')
                        ->join('tenancies as t', 't.id', '=', 'n.tenancy_id')->join('users as u', 'u.id', '=', 't.user_id')
                        ->join('rooms as r', 'r.id', '=', 't.room_id')->where('p.kos_id', $kosId)->where('p.status', 'pending')
                        ->orderByDesc('p.id')->first(['p.id', 'p.amount', 'u.name', 'r.number']);
                    $ringan = DB::table('invoice_adjustments as a')->join('invoices as n', 'n.id', '=', 'a.invoice_id')
                        ->join('tenancies as t', 't.id', '=', 'n.tenancy_id')->join('users as u', 'u.id', '=', 't.user_id')
                        ->join('rooms as r', 'r.id', '=', 't.room_id')->where('a.kos_id', $kosId)->where('a.status', 'pending')
                        ->orderByDesc('a.id')->first(['a.id', 'a.reason', 'u.name', 'r.number']);
                    $pilihan = $m->role === 'resident' ? [
                        ['payment', 'Pembayaran dikonfirmasi', "Pembayaran kamu di {$nama} sudah diterima.", "{$url}/my-tenancy"],
                        ['announcement', 'Pengumuman baru', "Ada pengumuman baru dari {$nama}.", "{$url}/announcements"],
                        ['request', 'Pengajuan kamu disetujui', "Pengajuan di {$nama} sudah disetujui.", "{$url}/my-tenancy"],
                        ['chat', "Obrolan · {$nama}", "Pengelola {$nama} membalas obrolan.", "{$url}/chat"],
                        ['adjustment', 'Keringanan disetujui', 'Ajuan keringanan tagihan kamu disetujui.', "{$url}/my-tenancy"],
                    ] : [
                        ['request', 'Pengajuan sewa baru', $sewa ? "{$sewa->email} ingin menyewa kamar {$sewa->number} di {$nama}. Cek datanya lalu setujui atau tolak." : "Ada pengajuan sewa di {$nama}. Cek daftar persetujuan.", $sewa ? "{$url}/approvals/invite/{$sewa->id}" : "{$url}/approvals"],
                        ['payment', 'Pembayaran menunggu konfirmasi', $bayar ? "{$bayar->name} (kamar {$bayar->number}) mengirim bukti transfer Rp ".number_format((int) $bayar->amount, 0, ',', '.')." di {$nama}. Periksa lalu konfirmasi." : "Ada bukti transfer di {$nama}. Cek riwayat pembayaran.", $bayar ? "{$url}/billing/{$bayar->id}/pembayaran" : "{$url}/billing/pembayaran"],
                        ['adjustment', 'Ajuan keringanan baru', $ringan ? "{$ringan->name} (kamar {$ringan->number}) di {$nama} minta keringanan tagihan. Alasan: {$ringan->reason}" : "Ada ajuan keringanan di {$nama}. Cek daftar persetujuan.", $ringan ? "{$url}/approvals/adjustment/{$ringan->id}" : "{$url}/approvals"],
                        ['chat', "Obrolan · {$nama}", "Ada pesan baru yang belum dibaca di obrolan {$nama}. Buka untuk membalasnya.", "{$url}/chat"],
                        ['announcement', 'Pengumuman baru', "Pengumuman baru di {$nama} sudah dikirim ke penghuni. Buka untuk melihat isinya.", "{$url}/announcements"],
                    ];
                    [$jenis, $judul, $isi, $link] = $pilihan[$i % 5];
                }
                $baris[] = [
                    'user_id' => $user->id, 'actor_id' => null, 'kos_id' => $kosId, 'type' => $jenis,
                    'title' => $judul, 'body' => $isi, 'link' => $link, 'qty' => 1,
                    'is_read' => $i >= 5, 'created_at' => now()->subHours($i * 7 + 1),
                ];
            }
            DB::table('notifications')->insert($baris);
        }
    }
}


