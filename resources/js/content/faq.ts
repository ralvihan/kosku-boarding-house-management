export type Kategori = { id: string; judul: string; tanya: [string, string][] };

export const kategori: Kategori[] = [
    { id: 'about', judul: 'Tentang KosKu', tanya: [
        ['KosKu itu apa?', 'Aplikasi untuk mencari kos dan mengelola sewa: kamar, penghuni, tagihan, pembayaran, pengumuman, obrolan, ulasan, dan promosi.'],
        ['Peran apa saja yang ada?', 'Pengguna, Penghuni, Pemilik, Pengelola, dan Administrator. Menu yang tampil mengikuti peranmu di kos tersebut.'],
        ['Apakah KosKu yang menyewakan kos?', 'Tidak. Sewa terjadi antara pemilik dan penghuni. KosKu membantu mencatat dan mengelolanya.'],
    ] },
    { id: 'account', judul: 'Akun dan masuk', tanya: [
        ['Cara membuat akun?', 'Tekan Daftar, isi data, lalu buat password. Ikuti email verifikasi jika diminta.'],
        ['Lupa password?', 'Tekan Lupa password di halaman masuk, lalu buka link pemulihan yang dikirim ke emailmu.'],
        ['Cara mengubah profil?', 'Buka Pengaturan, pilih Profil, masuk ke mode ubah, lalu simpan.'],
        ['Cara menghapus akun?', 'Buka Pengaturan, pilih Keamanan, lalu Hapus akun dan masukkan password. Tindakan ini tidak bisa dibatalkan. Jika akun masih terikat riwayat sewa, hubungi administrator.'],
    ] },
    { id: 'security', judul: 'Keamanan', tanya: [
        ['Apakah password saya aman?', 'Password disimpan dalam bentuk hash sehingga password asli tidak bisa dibaca. Pakai password panjang dan unik.'],
        ['Cara mengaktifkan verifikasi dua langkah?', 'Buka Pengaturan, pilih Keamanan, aktifkan autentikasi dua faktor, pindai kode QR dengan aplikasi autentikator, lalu masukkan kodenya. Simpan kode cadangan.'],
        ['Apa itu passkey?', 'Cara masuk tanpa mengetik password, memakai sidik jari, wajah, atau PIN perangkat. Kamu bisa menambahkannya di menu Keamanan.'],
        ['Akun saya seperti dipakai orang lain, harus apa?', 'Segera ganti password, aktifkan verifikasi dua langkah, hapus passkey yang tidak kamu kenal, lalu beri tahu pemilik kos atau administrator.'],
        ['Bagaimana menghindari penipuan?', 'Cek lokasi dan kondisi kos, pastikan nomor rekening milik pemilik yang benar, dan jangan pernah memberikan password atau kode verifikasi kepada siapa pun.'],
    ] },
    { id: 'search', judul: 'Cari kos', tanya: [
        ['Cara mencari kos?', 'Buka menu Cari kos, pakai pencarian dan filter, lalu buka kartu kos untuk melihat harga, fasilitas, aturan, lokasi, foto, dan ulasan.'],
        ['Cara menghubungi pemilik?', 'Pakai nomor kontak yang tertera di halaman detail kos.'],
        ['Apa arti Pilihan KosKu?', 'Kos yang sedang dipromosikan secara berbayar dan sudah disetujui administrator.'],
    ] },
    { id: 'rental', judul: 'Sewa dan penghuni', tanya: [
        ['Bagaimana menjadi penghuni?', 'Buat akun, lalu buka link undangan dari pemilik kos, lengkapi data, dan tunggu persetujuan.'],
        ['Link undangan tidak bisa dibuka?', 'Link berlaku satu jam dan sekali pakai. Minta pemilik membuat undangan baru.'],
        ['Bisa perpanjang atau pindah kamar?', 'Bisa diajukan dari menu Pengajuan. Perpanjangan dan pindah tipe kamar lewat pengajuan hanya untuk sewa bulanan.'],
        ['Bisa menyembunyikan nama dari daftar penghuni?', 'Bisa, atur di menu Penghuni, bagian Privasi.'],
    ] },
    { id: 'billing', judul: 'Tagihan dan pembayaran', tanya: [
        ['Cara membayar tagihan?', 'Transfer ke pemilik, buka tagihan, unggah bukti, lalu tunggu konfirmasi. Untuk pembayaran tunai, pemilik yang mencatatnya.'],
        ['Format bukti yang diterima?', 'JPG, PNG, WEBP, atau PDF.'],
        ['Bisa bayar sebagian?', 'Bisa, selama nominal tidak melebihi sisa tagihan. Status akan menjadi Dibayar sebagian.'],
        ['Bisa minta keringanan?', 'Ajukan dari tagihanmu dengan alasan yang jelas. Keputusan ada pada pemilik atau pengelola.'],
        ['Pembayaran saya ditolak?', 'Lihat catatannya, periksa nominal dan bukti, lalu kirim ulang.'],
    ] },
    { id: 'owner', judul: 'Pemilik dan pengelola', tanya: [
        ['Cara mendaftarkan kos?', 'Masuk, buka Daftar kos, isi data, lokasi, dan foto, lalu kirim. Administrator akan meninjaunya.'],
        ['Pengajuan kos ditolak?', 'Baca catatan peninjauan di Riwayat persetujuan, lalu ajukan banding lewat percakapan banding.'],
        ['Cara menambah pengelola?', 'Pemilik membuat kode undangan di halaman anggota. Kode berlaku tujuh hari.'],
        ['Cara mengelola kamar?', 'Buat tipe kamar beserta harganya, lalu tambahkan kamar. Status kamar bisa kosong, terisi, atau perbaikan.'],
        ['Berapa foto kos yang bisa diunggah?', 'Maksimal 8 foto per kos dengan format JPG, PNG, atau WEBP.'],
    ] },
    { id: 'promotion', judul: 'Promosi kos', tanya: [
        ['Siapa yang bisa mengajukan promosi?', 'Pemilik kos, dari menu Promosi.'],
        ['Bagaimana alurnya?', 'Transfer sesuai instruksi, unggah bukti, tunggu peninjauan administrator. Masa tayang dimulai saat disetujui.'],
        ['Di mana melihat hasil promosi?', 'Tekan ikon mata pada riwayat promosi untuk melihat tayangan, klik, rasio klik, dan grafiknya.'],
    ] },
    { id: 'communication', judul: 'Ulasan, obrolan, dan pengumuman', tanya: [
        ['Apakah nama saya tampil di ulasan?', 'Secara bawaan nama dan foto disembunyikan. Kamu bisa memilih menampilkannya.'],
        ['Siapa yang bisa ikut obrolan kos?', 'Penghuni aktif beserta pemilik dan pengelola kos tersebut.'],
        ['Di mana melihat pengumuman?', 'Di menu Pengumuman kos. Kamu juga mendapat notifikasi di aplikasi.'],
    ] },
];
