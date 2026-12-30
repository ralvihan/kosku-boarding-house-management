import { createApp } from 'vue';
import ConfirmDialog from '@/components/kosku/ConfirmDialog.vue';

// Pengganti window.confirm dengan dialog aplikasi. Hasilnya true kalau disetujui.
export function konfirmasi(pesan, tombol = 'Hapus') {
    return new Promise((selesai) => {
        const wadah = document.body.appendChild(document.createElement('div'));
        const app = createApp(ConfirmDialog, {
            pesan,
            tombol,
            onJawab: (ya) => {
                app.unmount();
                wadah.remove();
                selesai(ya);
            },
        });
        app.mount(wadah);
    });
}
