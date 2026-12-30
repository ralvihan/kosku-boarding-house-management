<script setup lang="ts">
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { LocateFixed } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const latitude = defineModel<string>('latitude', { required: true });
const longitude = defineModel<string>('longitude', { required: true });

const element = ref<HTMLElement | null>(null);
const info = ref('');
let map: L.Map | undefined;
let marker: L.Marker | undefined;
let watchId: number | undefined;
let latest: GeolocationPosition | undefined;
let waiting = false;

const pin = L.divIcon({
    className: '',
    html: '<div style="width:22px;height:22px;border-radius:50%;background:#d9623b;border:3px solid #fff;box-shadow:0 1px 6px #0006"></div>',
    iconSize: [22, 22],
    iconAnchor: [11, 11],
});

function set(lat: number, lng: number) {
    latitude.value = lat.toFixed(7);
    longitude.value = lng.toFixed(7);
}

function draw() {
    if (!map) return;
    const lat = Number(latitude.value);
    const lng = Number(longitude.value);
    if (latitude.value === '' || longitude.value === '' || !Number.isFinite(lat) || !Number.isFinite(lng)) {
        marker?.remove();
        marker = undefined;
        return;
    }
    if (!marker) {
        marker = L.marker([lat, lng], { draggable: true, icon: pin }).addTo(map);
        marker.on('dragend', () => {
            const point = marker!.getLatLng();
            set(point.lat, point.lng);
        });
    } else {
        marker.setLatLng([lat, lng]);
    }
    map.setView([lat, lng], Math.max(map.getZoom(), 17));
}

function apply(position: GeolocationPosition) {
    waiting = false;
    set(position.coords.latitude, position.coords.longitude);
    info.value = `Titik dipasang (akurasi sekitar ${Math.round(position.coords.accuracy)} m). Geser pin kalau kurang pas.`;
}

// GPS dipantau sejak awal kalau izin sudah ada, supaya tombolnya langsung mengisi.
function startWatching() {
    if (watchId !== undefined || !navigator.geolocation) return;
    watchId = navigator.geolocation.watchPosition(
        (position) => {
            latest = position;
            if (waiting) apply(position);
        },
        (error) => {
            waiting = false;
            info.value = error.code === error.PERMISSION_DENIED
                ? 'Izin lokasi ditolak. Aktifkan di browser, atau klik titik di peta.'
                : 'Lokasi belum terbaca. Coba lagi, atau klik titik di peta.';
            if (watchId !== undefined) navigator.geolocation.clearWatch(watchId);
            watchId = undefined;
        },
        { enableHighAccuracy: true, maximumAge: 60000, timeout: 15000 },
    );
}

function useMyLocation() {
    if (!navigator.geolocation) {
        info.value = 'Browser ini tidak mendukung lokasi.';
        return;
    }
    if (latest) return apply(latest);
    waiting = true;
    info.value = 'Mencari lokasi…';
    startWatching();
}

onMounted(async () => {
    map = L.map(element.value!).setView([-6.9, 107.61], 12);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    map.on('click', (event: L.LeafletMouseEvent) => set(event.latlng.lat, event.latlng.lng));
    draw();
    const permission = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
    if (permission?.state === 'granted' && map) startWatching();
});

watch([latitude, longitude], draw);

onBeforeUnmount(() => {
    if (watchId !== undefined) navigator.geolocation.clearWatch(watchId);
    map?.remove();
    map = undefined;
});
</script>

<template>
    <fieldset class="grid gap-3">
        <legend class="mb-1 text-sm font-medium">Titik lokasi kos</legend>
        <button type="button" class="inline-flex w-fit items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium" @click="useMyLocation">
            <LocateFixed class="size-4" /> Pakai lokasi saya sekarang
        </button>
        <p v-if="info" class="text-xs text-muted-foreground" role="status">{{ info }}</p>
        <div ref="element" class="relative z-0 h-72 w-full overflow-hidden rounded-lg border"></div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="grid gap-1 text-sm">Latitude
                <input data-isi="koordinat" v-model="latitude" inputmode="decimal" class="min-h-10 rounded-md border bg-background px-3" />
            </label>
            <label class="grid gap-1 text-sm">Longitude
                <input data-isi="koordinat" v-model="longitude" inputmode="decimal" class="min-h-10 rounded-md border bg-background px-3" />
            </label>
        </div>
    </fieldset>
</template>

