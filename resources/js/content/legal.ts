export type Bagian = { id: string; judul: string; isi: string[]; poin?: string[] };
export type Dokumen = { judul: string; href: string; diperbarui: string; bagian: Bagian[] };

const diperbarui = '29 Desember 2026';

export const dokumen: Record<'syarat' | 'privasi' | 'cookie', Dokumen> = {
    syarat: {
        judul: 'Syarat dan Ketentuan',
        href: '/terms',
        diperbarui,
        bagian: [
            { id: 'introduction', judul: 'Pendahuluan', isi: ['KosKu adalah aplikasi untuk mencari kos dan mengelola sewa, tagihan, pembayaran, pengumuman, obrolan, ulasan, serta promosi kos. Dengan membuat akun atau memakai KosKu, kamu menyetujui syarat ini.'] },
            { id: 'roles', judul: 'Peran pengguna', isi: ['Hak akses mengikuti peran akun di setiap kos.'], poin: ['Pengguna: mencari kos, mengelola profil, dan mendaftarkan kos.', 'Penghuni: melihat sewa, tagihan, pengumuman, obrolan, dan ulasan untuk kos yang ditempati.', 'Pemilik: mengelola data kos, kamar, penghuni, tagihan, pengelola, dan promosi.', 'Pengelola: membantu operasional kos sesuai akses yang diberikan.', 'Administrator: meninjau pengajuan kos, banding, dan promosi.'] },
            { id: 'account', judul: 'Akun', isi: ['Kamu wajib memakai data yang benar dan menjaga kerahasiaan password, kode dua faktor, kode cadangan, serta passkey. Aktivitas yang terjadi lewat akunmu dianggap aktivitasmu. Segera ubah password jika akunmu diduga dipakai orang lain.'] },
            { id: 'property-registration', judul: 'Pendaftaran dan data kos', isi: ['Pengajuan kos ditinjau administrator dan dapat disetujui atau ditolak. Pengajuan yang ditolak bisa diajukan banding lewat percakapan banding.', 'Pemilik bertanggung jawab atas kebenaran alamat, lokasi, harga, fasilitas, aturan, nomor kontak, dan foto, serta memastikan punya hak untuk menyewakan dan menampilkannya. Administrator dapat menonaktifkan kos yang melanggar ketentuan.'] },
            { id: 'rental', judul: 'Sewa dan undangan', isi: ['Perjanjian sewa terjadi antara pemilik kos dan penghuni. KosKu mencatat dan membantu mengelolanya, dan bukan pihak dalam perjanjian sewa.', 'Link undangan penghuni berlaku satu jam dan sekali pakai. Kode undangan pengelola berlaku tujuh hari. Jangan bagikan keduanya kepada orang yang tidak dituju.'] },
            { id: 'payment', judul: 'Tagihan dan pembayaran', isi: ['KosKu tidak memproses atau menampung uang sewa. Penghuni membayar langsung kepada pemilik, lalu mengunggah bukti transfer, atau pemilik mencatat pembayaran tunai. Pemilik atau pengelola mengonfirmasi atau menolak pembayaran.', 'Keringanan, perpanjangan, dan pindah kamar berlaku setelah disetujui. Perubahan harga tipe kamar tidak mengubah sewa dan tagihan yang sudah dibuat.'] },
            { id: 'promotion', judul: 'Promosi kos', isi: ['Pemilik dapat mengajukan promosi berbayar dengan tarif dan durasi yang tampil di halaman Promosi, lalu mengunggah bukti transfer. Masa tayang dimulai setelah administrator menyetujui.', 'Jumlah tayangan, klik, atau penyewa tidak dijamin. Permintaan pengembalian dana untuk pengajuan yang ditolak disampaikan kepada administrator sesuai instruksi pembayaran.'] },
            { id: 'content', judul: 'Ulasan, obrolan, dan konten', isi: ['Ulasan harus berdasarkan pengalaman sewa yang nyata. Nama dan foto penulis ulasan disembunyikan secara bawaan. Pemilik dapat membalas ulasan.'], poin: ['Dilarang mengunggah konten palsu, menghina, mengancam, diskriminatif, cabul, atau melanggar hukum.', 'Dilarang menyebarkan data pribadi orang lain tanpa izin.', 'Dilarang mengunggah bukti pembayaran palsu atau membuat penawaran kos fiktif.'] },
            { id: 'prohibitions', judul: 'Penyalahgunaan sistem', isi: ['Dilarang mencoba mengakses akun atau data kos lain, mengganggu layanan, memanipulasi tayangan atau klik promosi, mengambil data secara otomatis tanpa izin, atau mengunggah berkas berbahaya. Pelanggaran dapat berakibat pencabutan akses, penonaktifan kos, atau penghapusan akun.'] },
            { id: 'liability', judul: 'Batas tanggung jawab', isi: ['KosKu berusaha menjaga layanan tetap aman dan tersedia, tetapi tidak menjamin bebas gangguan. Periksa kondisi kos, identitas pemilik, dan nomor rekening sebelum membayar. Sengketa sewa diselesaikan antara penghuni dan pemilik. Ketentuan ini tidak menghapus hak yang dijamin hukum yang berlaku di Indonesia.'] },
            { id: 'changes', judul: 'Perubahan ketentuan', isi: ['Syarat ini dapat diperbarui. Tanggal pembaruan terakhir selalu tertulis di bawah judul. Memakai KosKu setelah pembaruan berarti kamu menyetujui versi terbaru.'] },
        ],
    },
    privasi: {
        judul: 'Kebijakan Privasi',
        href: '/privacy',
        diperbarui,
        bagian: [
            { id: 'introduction', judul: 'Pendahuluan', isi: ['Halaman ini menjelaskan data yang disimpan KosKu, alasan pemakaiannya, siapa yang bisa melihatnya, dan pilihan yang kamu miliki.'] },
            { id: 'data', judul: 'Data yang dikumpulkan', isi: ['Data yang disimpan bergantung pada fitur yang kamu pakai.'], poin: ['Akun: nama, email, nomor HP, password dalam bentuk hash, foto profil, sampul, serta data dua faktor dan passkey.', 'Kos: nama, alamat, koordinat lokasi, harga, fasilitas, aturan, nomor kontak, dan foto.', 'Sewa: kamar, tanggal, periode, harga, catatan, dan pengajuan.', 'Keuangan: tagihan, keringanan, catatan pembayaran, serta bukti transfer yang diunggah.', 'Interaksi: pesan obrolan, pengumuman, ulasan, suka, balasan, notifikasi, dan percakapan banding.', 'Teknis: data sesi, seperti alamat IP dan jenis peramban, serta hitungan tayangan dan klik promosi.'] },
            { id: 'usage', judul: 'Penggunaan data', isi: ['Data dipakai untuk proses masuk, menampilkan dan mengelola kos, mencatat sewa dan pembayaran, mengirim notifikasi serta email verifikasi atau pemulihan password, meninjau pengajuan, dan menjaga keamanan. KosKu tidak menjual data pribadimu.'] },
            { id: 'access', judul: 'Siapa yang bisa melihat', isi: ['Akses dibatasi sesuai peran.'], poin: ['Publik: informasi kos yang ditayangkan, foto, kontak kos, ulasan, dan foto profil yang sengaja ditampilkan.', 'Pemilik dan pengelola: data penghuni, sewa, tagihan, dan bukti pembayaran di kosnya.', 'Sesama penghuni: daftar penghuni dan pesan di obrolan kos. Kamu bisa menyembunyikan diri dari daftar penghuni.', 'Administrator: data akun dan kos yang diperlukan untuk meninjau pengajuan, banding, dan promosi.'] },
            { id: 'third-party', judul: 'Layanan pihak ketiga', isi: ['Peta memakai OpenStreetMap dan sebagian gambar halaman depan dimuat dari Unsplash, sehingga penyedia tersebut menerima informasi teknis seperti alamat IP. Tautan ke WhatsApp, Google, atau media sosial mengikuti kebijakan privasi masing-masing. Lokasi perangkat hanya dipakai jika kamu mengizinkannya di peramban.'] },
            { id: 'security', judul: 'Keamanan', isi: ['Password disimpan dengan hashing, sesi dienkripsi, permintaan dilindungi token CSRF, percobaan berulang dibatasi, dan bukti pembayaran disimpan di penyimpanan privat. Kamu bisa mengaktifkan verifikasi dua langkah atau passkey. Tidak ada sistem yang sepenuhnya bebas risiko, jadi jaga kerahasiaan akunmu.'] },
            { id: 'storage', judul: 'Penyimpanan data', isi: ['Data disimpan selama akun dan kos masih aktif atau selama diperlukan untuk riwayat sewa, pembukuan, penyelesaian sengketa, dan kewajiban hukum. Karena itu, sebagian catatan transaksi dapat tetap tersimpan setelah sewa berakhir.'] },
            { id: 'rights', judul: 'Hak pengguna', isi: ['Kamu dapat melihat dan mengubah data profil, mengatur tampilan namamu di ulasan dan daftar penghuni, serta meminta penghapusan akun dari menu Keamanan. Akun yang masih terikat riwayat sewa atau transaksi dapat memerlukan bantuan administrator untuk dihapus. Kamu juga dapat meminta akses, koreksi, atau penghapusan data sesuai Undang-Undang Pelindungan Data Pribadi.'] },
            { id: 'changes', judul: 'Perubahan kebijakan', isi: ['Kebijakan ini dapat diperbarui mengikuti perubahan fitur atau aturan. Tanggal pembaruan terakhir tertulis di bawah judul.'] },
        ],
    },
    cookie: {
        judul: 'Kebijakan Cookie',
        href: '/cookies',
        diperbarui,
        bagian: [
            { id: 'introduction', judul: 'Pendahuluan', isi: ['Cookie adalah berkas kecil yang disimpan peramban. KosKu juga memakai penyimpanan lokal peramban. Keduanya dipakai agar aplikasi berjalan dan mengingat pilihanmu.'] },
            { id: 'essential', judul: 'Cookie wajib', isi: ['Cookie ini diperlukan untuk masuk dan menjaga keamanan.'], poin: ['Cookie sesi: mempertahankan status masuk selama kamu memakai KosKu.', 'XSRF-TOKEN: melindungi permintaan dari pemalsuan.', 'Cookie ingat saya: dibuat hanya jika kamu memilih tetap masuk.'] },
            { id: 'preferences', judul: 'Preferensi tampilan', isi: ['Pilihanmu disimpan agar tidak perlu diatur ulang.'], poin: ['appearance: tema terang atau gelap.', 'sidebar_state: kondisi sidebar terbuka atau tertutup.', 'kosku-detail: data sementara untuk halaman detail, hilang saat tab ditutup.'] },
            { id: 'ads', judul: 'Iklan dan pelacakan', isi: ['KosKu tidak memakai cookie iklan pihak ketiga. Tayangan dan klik promosi kos dihitung di server KosKu.'] },
            { id: 'manage', judul: 'Mengelola cookie', isi: ['Kamu dapat menghapus atau memblokir cookie lewat pengaturan peramban. Jika cookie wajib diblokir, kamu tidak bisa masuk atau mengirim formulir.'] },
            { id: 'changes', judul: 'Perubahan kebijakan', isi: ['Kebijakan ini diperbarui jika cara KosKu memakai cookie berubah. Tanggal pembaruan terakhir tertulis di bawah judul.'] },
        ],
    },
};
