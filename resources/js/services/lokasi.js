import { ref } from 'vue';

// Lokasi pengguna, dipakai bersama oleh kartu dan detail kos.
export const posisi = ref(null);

export function mintaLokasi() {
    navigator.geolocation?.getCurrentPosition(
        ({ coords }) => (posisi.value = { latitude: coords.latitude, longitude: coords.longitude }),
        () => (posisi.value = null),
        { timeout: 10000, maximumAge: 300000 },
    );
}

// Jarak garis lurus (rumus haversine), sama dengan hitungan di server.
export function jarakDariKamu(kos) {
    if (!posisi.value || kos?.latitude == null || kos?.longitude == null) return '';
    const rad = (d) => (d * Math.PI) / 180;
    const { latitude, longitude } = posisi.value;
    const a =
        Math.sin(rad(kos.latitude - latitude) / 2) ** 2 +
        Math.cos(rad(latitude)) * Math.cos(rad(kos.latitude)) * Math.sin(rad(kos.longitude - longitude) / 2) ** 2;
    const km = 6371.0088 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return `${km < 1 ? `${Math.round(km * 1000)} m` : `${km.toFixed(1)} km`} dari kamu`;
}
