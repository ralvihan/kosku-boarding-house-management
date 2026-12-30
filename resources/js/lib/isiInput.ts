// Batasi isi input lewat atribut data-isi. Capture supaya jalan sebelum v-model.
const buang: Record<string, RegExp> = {
    huruf: /[^\p{L}\s.,'-]/gu,
    angka: /\D/g,
    telepon: /(?!^\+)\D/g,
    koordinat: /[^0-9.-]/g,
    kode: /[^\p{L}\d-]/gu,
};

document.addEventListener('input', (event) => {
    const el = event.target as HTMLInputElement;
    const pola = buang[el.dataset?.isi ?? ''];
    if (!pola || el.type === 'number') return;
    const bersih = el.value.replace(pola, '');
    if (bersih !== el.value) el.value = bersih;
}, true);

// Input type="number" masih menerima e, + dan -, jadi ditolak sebelum masuk.
document.addEventListener('beforeinput', (event) => {
    const e = event as InputEvent;
    const el = e.target as HTMLInputElement;
    if (el.type !== 'number' || !el.dataset.isi) return;
    const teks = e.data ?? e.dataTransfer?.getData('text/plain') ?? '';
    if ((el.dataset.isi === 'desimal' ? /[^0-9.,]/ : /\D/).test(teks)) e.preventDefault();
}, true);
