export const rentalPeriods = [
    { value: 'daily', label: 'Harian', unit: 'hari', price: 'price_daily' },
    { value: 'weekly', label: 'Mingguan', unit: 'minggu', price: 'price_weekly' },
    { value: 'monthly', label: 'Bulanan', unit: 'bulan', price: 'price_monthly' },
    { value: 'yearly', label: 'Tahunan', unit: 'tahun', price: 'price_yearly' },
] as const;

export const periodOf = (value: string) => rentalPeriods.find((period) => period.value === value) ?? rentalPeriods[2];

export type KosFormData = {
    name: string;
    description: string;
    address: string;
    village: string;
    district: string;
    city: string;
    postal_code: string;
    gender_type: string;
    rental_periods: string[];
    contact_phone: string;
    latitude: string;
    longitude: string;
    rules: string[];
    facilities: string[];
};

const clean = (items: string[]) => items.map((item) => item.trim()).filter(Boolean);

export const kosPayload = (form: KosFormData) => ({
    ...form,
    rules: clean(form.rules).join('\n'),
    facilities: clean(form.facilities),
    latitude: form.latitude === '' ? null : Number(form.latitude),
    longitude: form.longitude === '' ? null : Number(form.longitude),
});
