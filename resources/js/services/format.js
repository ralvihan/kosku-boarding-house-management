const rupiahFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

export const rupiah = (value) => rupiahFormatter.format(value ?? 0);

export const genderLabel = {
    putra: 'Putra',
    putri: 'Putri',
    campur: 'Campur',
};

export const roomStatusLabel = {
    available: 'Kosong',
    occupied: 'Terisi',
    maintenance: 'Perbaikan',
};

export function waLink(phone, text = '') {
    const digits = String(phone || '').replace(/\D/g, '');
    if (!digits) return '';
    const international = digits.startsWith('0')
        ? `62${digits.slice(1)}`
        : digits.startsWith('62')
          ? digits
          : `62${digits}`;
    return `https://wa.me/${international}${text ? `?text=${encodeURIComponent(text)}` : ''}`;
}
