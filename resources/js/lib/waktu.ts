// Waktu dari server disimpan dalam UTC.
export function keDate(value: string): Date {
    if (value.length === 10) return new Date(`${value}T00:00:00`);
    const iso = value.replace(' ', 'T');
    return new Date(/(Z|[+-]\d{2}:?\d{2})$/.test(iso) ? iso : `${iso}Z`);
}

const format = (value: string | null | undefined, options: Intl.DateTimeFormatOptions) =>
    value ? keDate(value).toLocaleString('id-ID', options) : '';

export const tanggal = (value: string | null | undefined) => format(value, { day: 'numeric', month: 'long', year: 'numeric' });
export const jam = (value: string | null | undefined) => format(value, { hour: '2-digit', minute: '2-digit' });
export const waktu = (value: string | null | undefined) =>
    format(value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
export const periode = (value: string | null | undefined) =>
    value ? format(`${value.slice(0, 7)}-01`, { month: 'long', year: 'numeric' }) : '';

function relatifAsli(value: string): string {
    const menit = Math.floor((Date.now() - keDate(value).getTime()) / 60000);
    if (menit < 1) return 'Baru saja';
    if (menit < 60) return `${menit} menit lalu`;
    if (menit < 1440) return `${Math.floor(menit / 60)} jam lalu`;
    return tanggal(value);
}

export function relatif(nilai: string) {
    const waktu = new Date(String(nilai).replace(' ', 'T'));
    if (Date.now() - waktu.getTime() > 7 * 86400000) {
        return waktu.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    }
    return relatifAsli(nilai);
}
