// Foto profil dan sampul tidak bisa diklik kanan, diseret, atau dibuka di tab baru,
// kecuali yang ditandai data-foto-sendiri (halaman profil milik user sendiri).
const TERKUNCI = 'img[src*="/api/public/avatars/"]:not([data-foto-sendiri])';

function tahan(event: Event) {
    if (event.target instanceof Element && event.target.matches(TERKUNCI)) {
        event.preventDefault();
    }
}

if (typeof document !== 'undefined') {
    document.addEventListener('contextmenu', tahan, true);
    document.addEventListener('dragstart', tahan, true);
    // Ctrl+klik / klik tengah pada foto yang berada di dalam tautan.
    document.addEventListener('auxclick', tahan, true);
    document.addEventListener('click', (event) => (event.ctrlKey || event.metaKey) && tahan(event), true);
}
