// Pesan validasi bawaan browser mengikuti bahasa browser; ganti ke bahasa Indonesia.
type Field = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

function pesan(field: Field): string {
    const v = field.validity;
    if (v.valueMissing) return 'Kolom ini wajib diisi.';
    if (v.typeMismatch) return 'Format isian tidak valid.';
    if (v.badInput) return 'Masukkan nilai yang valid.';
    if (v.rangeUnderflow) return `Nilai minimal ${(field as HTMLInputElement).min}.`;
    if (v.rangeOverflow) return `Nilai maksimal ${(field as HTMLInputElement).max}.`;
    if (v.tooShort) return 'Isian terlalu pendek.';
    if (v.tooLong) return 'Isian terlalu panjang.';
    return 'Isian tidak valid.';
}

export function pasangPesanValidasi(): void {
    if (typeof document === 'undefined') return;
    document.addEventListener(
        'invalid',
        (event) => {
            const field = event.target as Field;
            field.setCustomValidity('');
            if (!field.validity.valid) field.setCustomValidity(pesan(field));
        },
        true,
    );
    const reset = (event: Event) => (event.target as Field).setCustomValidity?.('');
    document.addEventListener('input', reset, true);
    document.addEventListener('change', reset, true);
}
