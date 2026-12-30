import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const sections = ['banding', 'tipe', 'keringanan', 'pembayaran', 'saya'];

export function useSection() {
    const page = usePage();

    return computed(() => {
        const last = page.url.split('?')[0].split('/').pop() ?? '';

        // Nama di URL (Inggris) diterjemahkan ke nama bagian di kode.
        const nama = ({ types: 'tipe', history: 'saya', appeals: 'banding', payments: 'pembayaran', adjustment: 'keringanan' } as Record<string, string>)[last] ?? last;

        return sections.includes(nama) ? nama : '';
    });
}

