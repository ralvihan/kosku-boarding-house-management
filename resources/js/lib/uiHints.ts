const SKIP = ['checkbox', 'radio', 'file', 'hidden', 'submit', 'button', 'range', 'color'];

const EXAMPLES: [RegExp, string][] = [
    [/email/, 'nama@email.com'],
    [/password|kata sandi/, '••••••••'],
    [/hp|telepon|whatsapp|^tel/, '08xxxxxxxxxx'],
    [/search|cari/, 'Cari…'],
    [/harga|nominal|biaya|jumlah|deposit/, 'Contoh: 500.000'],
    [/nama kos/, 'Contoh: Kos Melati'],
    [/nama/, 'Nama lengkap'],
    [/alamat/, 'Jalan, nomor, RT/RW'],
    [/kecamatan/, 'Contoh: Coblong'],
    [/kota/, 'Contoh: Bandung'],
    [/latitude|lintang/, 'Contoh: -6.9005'],
    [/longitude|bujur/, 'Contoh: 107.6370'],
    [/fasilitas/, 'Wi-Fi, parkir, dapur'],
    [/aturan/, 'Contoh: jam malam 22.00'],
    [/deskripsi|catatan|alasan|keterangan/, 'Tulis di sini…'],
    [/judul/, 'Judul singkat'],
    [/nomor|kamar/, 'Contoh: A-01'],
    [/kode/, 'Kode dari pemilik'],
];

function labelText(label: HTMLLabelElement): Text | undefined {
    const walker = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
        const node = walker.currentNode as Text;
        if (node.textContent?.trim() && !node.parentElement?.closest('select, textarea, button')) {
            return node;
        }
    }
}

function colorStars() {
    document.querySelectorAll<HTMLElement>('label, legend, label span, legend span, dt, h3').forEach((el) => {
        el.childNodes.forEach((node) => {
            if (node.nodeType !== Node.TEXT_NODE || el.classList.contains('req-star')) return;
            const value = node.textContent ?? '';
            if (!/\*\s*$/.test(value)) return;
            const star = document.createElement('span');
            star.className = 'req-star';
            star.textContent = ' *';
            // Dibungkus satu span supaya bintang tidak turun baris di label grid.
            const wrap = document.createElement('span');
            node.before(wrap);
            node.textContent = value.replace(/\s*\*\s*$/, '');
            wrap.append(node, star);
        });
    });
}

function decorate() {
    colorStars();
    document.querySelectorAll<HTMLInputElement>('input, textarea, select').forEach((el) => {
        if (SKIP.includes(el.type)) return;

        const label = el.labels?.[0];
        const text = label && labelText(label);
        const name = text?.textContent?.replace('*', '').trim();

        if (el.tagName !== 'SELECT' && !el.getAttribute('placeholder') && !['date', 'time', 'month'].includes(el.type)) {
            const key = `${el.type} ${name ?? ''}`.toLowerCase();
            const example = EXAMPLES.find(([pattern]) => pattern.test(key))?.[1];
            el.setAttribute('placeholder', example ?? (el.getAttribute('aria-label') || 'Tulis di sini…'));
        }

        if (el.required && label && text && !label.querySelector('.req-star') && !text.textContent?.includes('*')) {
            const wrap = document.createElement('span');
            const star = document.createElement('span');
            star.className = 'req-star';
            star.textContent = ' *';
            text.before(wrap);
            wrap.append(text, star);
        }
    });
}

if (typeof window !== 'undefined') {
    let queued = false;
    new MutationObserver(() => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            decorate();
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
}
