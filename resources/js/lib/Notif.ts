type Notif = { type: string; title: string; body: string; actor: { name: string } | null };

// Keterangan untuk notifikasi yang isinya dari server cuma nama kos / teks generik.
const keterangan: Record<string, (nama: string, kos: string) => string> = {
    'Pengajuan penonaktifan kos': (nama, kos) => `${nama} mengajukan penonaktifan ${kos}.`,
    'Banding penangguhan kos': (nama, kos) => `${nama} mengajukan banding penangguhan ${kos}.`,
    'Banding pengajuan kos': (nama, kos) => `${nama} mengajukan banding pendaftaran ${kos}.`,
    'Pengingat banding': (nama, kos) => `${nama} menunggu tanggapan banding ${kos}.`,
    'Admin membalas banding kamu': (_, kos) => `Ada balasan baru untuk banding ${kos}.`,
    'Banding ditolak': (_, kos) => `Banding untuk ${kos} belum bisa diterima.`,
    'Kos diaktifkan kembali': (_, kos) => `${kos} sudah aktif lagi.`,
    'Pengumuman baru': (nama, kos) => `${nama} membuat pengumuman di ${kos}`,
    'Pengumuman diperbarui': (nama, kos) => `${nama} memperbarui pengumuman di ${kos}`,
    'Pengelola baru bergabung': (nama, kos) => `${nama} bergabung sebagai pengelola ${kos}.`,
    'Pembayaran tunai diterima': (nama, kos) => `${nama} mencatat pembayaran tunai di ${kos}.`,
    'Pembayaran diterima': (nama, kos) => `${nama} mengonfirmasi pembayaran di ${kos}.`,
    'Pembayaran ditolak': (nama, kos) => `${nama} menolak pembayaran di ${kos}.`,
    'Keringanan menunggu persetujuan': (nama, kos) => `${nama} mengajukan keringanan di ${kos}.`,
    'Ulasan baru': (nama, kos) => `${nama} menulis ulasan untuk ${kos}.`,
};

export function kalimat(n: Notif): { judul: string; deskripsi: string } {
    const [asli, kosJudul] = n.title.split(' · ');
    const nama = n.actor?.name ?? 'Admin';
    const di = kosJudul ? ` di ${kosJudul}` : '';

    if (n.type === 'chat') {
        return { judul: `Pesan baru${di}`, deskripsi: n.body };
    }

    // Judul berupa kalimat ("Menyetujui pindah kamar ...") dipecah jadi judul + keterangan.
    const rinci = asli.match(/^(Menyetujui|Menolak|Mendaftarkan|Mengonfirmasi) (.+)$/);
    if (rinci) {
        const [, kerja, sisa] = rinci;
        const benda = sisa.startsWith('pembayaran') ? 'Pembayaran' : 'Pengajuan';
        const judul = {
            Menyetujui: 'Pengajuan disetujui',
            Menolak: `${benda} ditolak`,
            Mendaftarkan: 'Kamu terdaftar sebagai penghuni',
            Mengonfirmasi: 'Pembayaran dikonfirmasi',
        }[kerja] as string;

        return { judul, deskripsi: `${nama} ${kerja.toLowerCase()} ${sisa}${di}.` };
    }

    if (asli === 'Pengajuan kos ditolak, kamu bisa ajukan banding') {
        return { judul: 'Pengajuan kos ditolak', deskripsi: `${n.body.replace(/\.$/, '')}. Kamu bisa ajukan banding.` };
    }

    // Data lama masih memakai judul "Pengajuan nonaktif kos".
    const judul = asli === 'Pengajuan nonaktif kos' ? 'Pengajuan penonaktifan kos' : asli;
    const buat = keterangan[judul];
    if (!buat) return { judul, deskripsi: n.body };

    const kos = kosJudul ?? n.body;
    const deskripsi = buat(nama, kos);

    // Isi pengumuman ikut ditampilkan.
    return { judul, deskripsi: judul.startsWith('Pengumuman') ? `${deskripsi}: ${n.body}` : deskripsi };
}
