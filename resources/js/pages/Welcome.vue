<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { api } from '@/services/publicApi';
import KosCard from '@/components/kosku/KosCard.vue';
import PublicNavbar from '@/components/kosku/PublicNavbar.vue';

const u = (id, w = 1000) =>
    `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=${w}&q=80`;
const IMG = {
    hero: u('1568605114967-8130f3a36994', 1800),
    cards: [
        u('1522708323590-d24dbb6b0267'),
        u('1502672260266-1c1ef2d93688'),
        u('1560448204-e02f11c3d0e2'),
        u('1493809842364-78817add7ffb'),
        u('1555854877-bab0e564b8d5'),
        u('1540518614846-7eded433c457'),
    ],
    thumbs: [
        u('1522708323590-d24dbb6b0267', 200),
        u('1493809842364-78817add7ffb', 200),
        u('1560448204-e02f11c3d0e2', 200),
    ],
    big: u('1522202176988-66273c2fd55f', 1000),
};
const hideBroken = (e) => {
    e.target.style.display = 'none';
};
// kos yang belum punya foto memakai 3 foto stok sampai pemilik mengunggah foto aslinya
const stockPhotos = (k) =>
    [0, 1, 2].map((j) => IMG.cards[(k.id + j) % IMG.cards.length]);

const partners = [
    { id: 'itb', name: 'Institut Teknologi Bandung', domain: 'itb.ac.id' },
    {
        id: 'telkom',
        name: 'Telkom University',
        domain: 'telkomuniversity.ac.id',
    },
    { id: 'ui', name: 'Universitas Indonesia', domain: 'ui.ac.id' },
    { id: 'brawijaya', name: 'Universitas Brawijaya', domain: 'ub.ac.id' },
];
const logoFail = reactive({});
function logoFor(campus) {
    if (logoFail[campus.id]) return '';
    return `https://www.google.com/s2/favicons?domain=${campus.domain}&sz=128`;
}

const inertiaPage = usePage();
const publicNavLinks = [
    { to: '/#tentang', label: 'Tentang' },
    { to: '/#rekomendasi', label: 'Kos' },
    { to: '/#langkah', label: 'Cara kerja' },
];
const root = ref(null);
const featuredKosList = ref([]);
const nearbyKosList = ref([]);
const registeredKosCount = ref(null);
const campuses = ref([]);
const search = ref('');
const campusId = ref('');
const location = ref(null);
const loading = ref(false);
const nearbyLoading = ref(false);
const locationLoading = ref(false);
const locationError = ref('');
const error = ref('');
const page = ref(0);
const perPage = 3;

const pageCount = computed(() =>
    Math.max(1, Math.ceil(featuredKosList.value.length / perPage)),
);
const visibleKos = computed(() =>
    featuredKosList.value.slice(
        page.value * perPage,
        page.value * perPage + perPage,
    ),
);
const nearbyKos = computed(() =>
    nearbyKosList.value.filter((k) => k.distance_km != null).slice(0, 3),
);
function queryString() {
    const params = new URLSearchParams();
    if (search.value.trim()) params.set('q', search.value.trim());
    if (campusId.value) params.set('campus_id', campusId.value);
    return params.toString();
}

async function load() {
    loading.value = true;
    error.value = '';
    page.value = 0;
    try {
        const query = queryString();
        featuredKosList.value = await api.get(
            `/public/kos/featured${query ? `?${query}` : ''}`,
        );
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function requestLocation() {
    locationError.value = '';
    if (!navigator.geolocation) {
        locationLoading.value = false;
        locationError.value =
            'Browser ini belum mendukung akses lokasi. Kamu tetap bisa mencari lewat kampus atau kota.';
        return;
    }
    locationLoading.value = true;
    navigator.geolocation.getCurrentPosition(
        async ({ coords }) => {
            location.value = {
                latitude: coords.latitude,
                longitude: coords.longitude,
            };
            locationLoading.value = false;
            await loadNearby();
        },
        () => {
            locationLoading.value = false;
            locationError.value =
                'Lokasi tidak tersedia. Izinkan akses lokasi untuk melihat rekomendasi terdekat.';
        },
        { timeout: 10000, maximumAge: 300000 },
    );
}

async function loadNearby() {
    if (!location.value) return;
    nearbyLoading.value = true;
    locationError.value = '';
    const params = new URLSearchParams({
        lat: String(location.value.latitude),
        lng: String(location.value.longitude),
    });
    try {
        nearbyKosList.value = await api.get(`/public/kos?${params}`);
    } catch (e) {
        locationError.value = e.message;
    } finally {
        nearbyLoading.value = false;
    }
}

function distanceText(km) {
    if (km == null) return '';
    return km < 1 ? `${Math.round(km * 1000)} m` : `${km.toFixed(1)} km`;
}

function distanceLabel(k) {
    if (k.distance_km != null)
        return `${distanceText(k.distance_km)} dari kamu`;
    if (k.campus_distance_km != null)
        return `${distanceText(k.campus_distance_km)} dari kampus`;
    return '';
}

function turn(step) {
    page.value = (page.value + step + pageCount.value) % pageCount.value;
}

let observer = null;

function setupReveal() {
    const items = root.value ? root.value.querySelectorAll('.rv') : [];
    const reduce = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    if (reduce || !('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('in'));
        return;
    }
    observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('in');
                    observer.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );
    items.forEach((el) => observer.observe(el));
}

onMounted(async () => {
    setupReveal();
    try {
        campuses.value = await api.get('/public/campuses');
    } catch (e) {
        error.value = e.message;
    }
    await load();
    try {
        const registeredKos = await api.get('/public/kos');
        registeredKosCount.value = registeredKos.length;
    } catch (e) {
        error.value = e.message;
    }
    requestLocation();
});

onBeforeUnmount(() => {
    if (observer) observer.disconnect();
});
</script>

<template>
    <Head title="Temukan Kos Impianmu" />
    <main ref="root" class="lp">
        <PublicNavbar :links="publicNavLinks" />

        <section id="tentang" class="lp-hero">
            <div class="lp-hero-media" aria-hidden="true">
                <img :src="IMG.hero" alt="" @error="hideBroken" />
            </div>
            <ol class="lp-steps">
                <li class="on">1</li>
                <li>2</li>
                <li>3</li>
            </ol>
            <div class="lp-hero-copy">
                <small>Cari kos tanpa ribet</small>
                <h1>Temukan Kos Impianmu, Dekat Kampus!</h1>
                <div class="lp-hero-cta">
                    <a href="#pencarian" class="lp-cta">Cari Kos Sekarang</a>
                </div>
            </div>
            <a href="#pilihan" class="lp-know">
                <strong
                    >Lihat Lebih
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                </strong>
                <div class="lp-know-card">
                    <span class="lp-dots"
                        ><img
                            v-for="(src, i) in IMG.thumbs"
                            :key="i"
                            :src="src"
                            alt=""
                            @error="hideBroken"
                    /></span>
                    <p>
                        <b>Kos Pilihan</b>Temukan rumah baru dekat kampus, satu
                        per satu.
                    </p>
                </div>
            </a>
        </section>

        <section class="lp-partners rv">
            <div class="lp-follow">
                <span>Follow</span>
                <div class="lp-socials">
                    <a
                        href="https://www.instagram.com/"
                        target="_blank"
                        rel="noopener"
                        aria-label="Instagram"
                    >
                        <svg viewBox="0 0 24 24">
                            <defs>
                                <radialGradient
                                    id="lp-ig"
                                    cx="30%"
                                    cy="107%"
                                    r="150%"
                                >
                                    <stop offset="0" stop-color="#fdf497" />
                                    <stop offset=".05" stop-color="#fdf497" />
                                    <stop offset=".45" stop-color="#fd5949" />
                                    <stop offset=".6" stop-color="#d6249f" />
                                    <stop offset=".9" stop-color="#285aeb" />
                                </radialGradient>
                            </defs>
                            <rect width="24" height="24" fill="url(#lp-ig)" />
                            <rect
                                x="6"
                                y="6"
                                width="12"
                                height="12"
                                rx="3.6"
                                fill="none"
                                stroke="#fff"
                                stroke-width="1.5"
                            />
                            <circle
                                cx="12"
                                cy="12"
                                r="2.8"
                                fill="none"
                                stroke="#fff"
                                stroke-width="1.5"
                            />
                            <circle cx="15.9" cy="8.1" r=".9" fill="#fff" />
                        </svg>
                    </a>
                    <a
                        href="https://www.tiktok.com/"
                        target="_blank"
                        rel="noopener"
                        aria-label="TikTok"
                    >
                        <svg viewBox="0 0 24 24">
                            <rect width="24" height="24" fill="#000" />
                            <g transform="translate(6.6 5.8) scale(.46)">
                                <path
                                    transform="translate(-1.3 -1.1)"
                                    fill="#25f4ee"
                                    d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"
                                />
                                <path
                                    transform="translate(1.3 1.1)"
                                    fill="#fe2c55"
                                    d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"
                                />
                                <path
                                    fill="#fff"
                                    d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"
                                />
                            </g>
                        </svg>
                    </a>
                    <a
                        href="https://x.com/"
                        target="_blank"
                        rel="noopener"
                        aria-label="X"
                    >
                        <svg viewBox="0 0 24 24">
                            <rect width="24" height="24" fill="#000" />
                            <path
                                transform="translate(6.2 6.2) scale(.48)"
                                fill="#fff"
                                d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"
                            />
                        </svg>
                    </a>
                </div>
            </div>
            <span v-for="campus in partners" :key="campus.id" class="lp-campus">
                <img
                    v-if="logoFor(campus)"
                    :src="logoFor(campus)"
                    :alt="campus.name"
                    @error="logoFail[campus.id] = true"
                />
                <svg
                    v-else
                    width="26"
                    height="26"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path
                        d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"
                    />
                    <path d="M22 10v6" />
                    <path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5" />
                </svg>
                <em>{{ campus.name }}</em>
            </span>
        </section>

        <section id="pencarian" class="lp-search rv">
            <div class="lp-search-head">
                <h2>Cari kos yang cocok</h2>
                <p>
                    Cari berdasarkan nama atau alamat, lalu filter sesuai
                    kampus.
                </p>
            </div>
            <form @submit.prevent="load">
                <label class="lp-field"
                    ><span>Kata kunci</span
                    ><input
                        v-model="search"
                        placeholder="Nama kos, alamat, atau kota"
                /></label>
                <label class="lp-field"
                    ><span>Dekat kampus</span>
                    <select v-model="campusId" @change="load">
                        <option value="">Semua kampus</option>
                        <option
                            v-for="campus in campuses"
                            :key="campus.id"
                            :value="campus.id"
                        >
                            {{ campus.name }}, {{ campus.city }}
                        </option>
                    </select>
                </label>
                <div class="lp-actions">
                    <button
                        type="button"
                        class="lp-ghost"
                        :class="{ on: location }"
                        @click="requestLocation"
                    >
                        <svg
                            width="16"
                            height="16"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                        >
                            <path
                                d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"
                            />
                        </svg>
                        {{ location ? 'Lokasi aktif' : 'Kos dekat saya' }}
                    </button>
                    <button class="lp-cta">Cari kos</button>
                </div>
            </form>
            <p v-if="location" class="lp-note">
                Jarak dihitung dari lokasi perangkatmu.
            </p>
            <p v-if="error" class="err">{{ error }}</p>
        </section>

        <section id="rekomendasi" class="lp-section">
            <div class="lp-head rv">
                <div>
                    <h2>Rekomendasi terdekat</h2>
                    <p>Kos terdaftar yang paling dekat dari lokasi kamu.</p>
                </div>
                <button
                    type="button"
                    class="lp-ghost"
                    :disabled="locationLoading"
                    @click="requestLocation"
                >
                    {{
                        locationLoading
                            ? 'Mencari lokasi...'
                            : location
                              ? 'Perbarui lokasi'
                              : 'Aktifkan lokasi'
                    }}
                </button>
            </div>
            <p v-if="locationError" class="lp-location-error">
                {{ locationError }}
            </p>
            <div class="lp-cards">
                <KosCard
                    v-for="(k, i) in nearbyKos"
                    :key="k.id"
                    :kos="k"
                    :index="i"
                    :fallback="stockPhotos(k)"
                    :distance="distanceLabel(k)"
                />
                <p v-if="nearbyLoading" class="lp-empty">
                    Mencari kos terdekat...
                </p>
                <p v-else-if="!location && !locationLoading" class="lp-empty">
                    Izinkan akses lokasi browser untuk melihat kos di sekitar
                    kamu.
                </p>
                <p
                    v-else-if="location && !nearbyKos.length && !locationError"
                    class="lp-empty"
                >
                    Belum ada kos terdaftar dengan koordinat di sekitar lokasi
                    kamu.
                </p>
            </div>
        </section>

        <section id="populer" class="lp-section">
            <div class="lp-head rv">
                <div>
                    <h2>Pilihan KosKu</h2>
                    <p>
                        {{
                            loading
                                ? 'Memuat kos...'
                                : `${featuredKosList.length} kos pilihan sesuai pencarian dan filter`
                        }}
                    </p>
                </div>
                <div class="lp-arrows">
                    <button aria-label="Sebelumnya" @click="turn(-1)">‹</button
                    ><button
                        class="dark"
                        aria-label="Berikutnya"
                        @click="turn(1)"
                    >
                        ›
                    </button>
                </div>
            </div>
            <div class="lp-cards">
                <KosCard
                    v-for="(k, i) in visibleKos"
                    :key="k.id"
                    :kos="k"
                    :index="i"
                    :fallback="stockPhotos(k)"
                    :distance="distanceLabel(k)"
                />
                <p v-if="!loading && !featuredKosList.length" class="lp-empty">
                    {{
                        search.trim() || campusId
                            ? 'Belum ada Pilihan KosKu yang sesuai pencarian. Coba kata kunci atau kampus lain.'
                            : 'Pilihan KosKu akan segera hadir.'
                    }}
                </p>
            </div>
            <div v-if="pageCount > 1" class="lp-pager">
                <button
                    v-for="n in pageCount"
                    :key="n"
                    type="button"
                    class="lp-bar"
                    :class="{ on: n - 1 === page }"
                    :aria-label="`Halaman ${n}`"
                    @click="page = n - 1"
                ></button>
            </div>
        </section>

        <section id="langkah" class="lp-section lp-flow">
            <h2 class="rv">Cari Kos Semudah Ini!</h2>
            <p class="rv" style="--d: 0.08s">
                Tiga langkah dari mencari sampai mulai tinggal.
            </p>
            <div class="lp-flow-row">
                <div class="lp-flow-card rv" style="--d: 0.05s">
                    <svg
                        class="lp-bg-icon"
                        style="width: 46%"
                        viewBox="3.6 1.6 16.8 20.8"
                        fill="none"
                        stroke="currentColor"
                        stroke-width=".8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"
                        />
                        <circle cx="12" cy="10" r="3" />
                    </svg>
                    <span class="lp-ico solid">
                        <svg
                            width="26"
                            height="26"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            stroke="currentColor"
                            stroke-width="1.6"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"
                            />
                            <circle
                                cx="12"
                                cy="10"
                                r="3"
                                style="fill: var(--bg); stroke: var(--bg)"
                            />
                        </svg>
                    </span>
                    <div>
                        <h3>Cari lokasi</h3>
                        <p>
                            Pilih kampus atau aktifkan lokasi, lalu lihat kos
                            terdekat lengkap dengan jarak, harga, dan jumlah
                            kamar kosong.
                        </p>
                    </div>
                </div>
                <div class="lp-flow-card hot rv" style="--d: 0.15s">
                    <svg
                        class="lp-hot-icon"
                        viewBox="2.4 2 19.2 19.6"
                        fill="none"
                        stroke="currentColor"
                        stroke-width=".8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8" />
                        <path
                            d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"
                        />
                    </svg>
                    <span class="lp-ico">
                        <svg
                            width="24"
                            height="24"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            stroke="currentColor"
                            stroke-width="1.6"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"
                            />
                        </svg>
                    </span>
                    <div>
                        <h3>Hubungi pengelola</h3>
                        <p>
                            Bandingkan harga dan fasilitas, lalu hubungi pemilik
                            langsung dari halaman kos.
                        </p>
                    </div>
                    <a href="#populer">LIHAT KOS ›</a>
                </div>
                <div class="lp-flow-card rv" style="--d: 0.25s">
                    <svg
                        class="lp-bg-icon"
                        viewBox="1.6 4.4 20.8 15.2"
                        fill="none"
                        stroke="currentColor"
                        stroke-width=".8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <rect x="2" y="5" width="20" height="14" rx="2" />
                        <line x1="2" y1="10" x2="22" y2="10" />
                    </svg>
                    <span class="lp-ico solid">
                        <svg
                            width="26"
                            height="26"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            stroke="currentColor"
                            stroke-width="1.6"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <rect x="2" y="5" width="20" height="14" rx="2.5" />
                            <line
                                x1="2"
                                y1="10"
                                x2="22"
                                y2="10"
                                style="stroke: var(--bg); stroke-width: 2.4"
                            />
                        </svg>
                    </span>
                    <div>
                        <h3>Bayar &amp; mulai tinggal</h3>
                        <p>
                            Bayar sewa lewat transfer, unggah buktinya, dan
                            pengelola langsung mengonfirmasi. Tinggal bawa
                            barang dan masuk kamar.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="lp-section lp-big">
            <div class="lp-big-photo rv">
                <img :src="IMG.big" alt="" loading="lazy" @error="hideBroken" />
            </div>
            <div class="lp-big-copy rv" style="--d: 0.1s">
                <h2>
                    <span class="l1">TEMUKAN RUMAH</span>
                    <span class="l2">KEDUAMU BERSAMA</span>
                    <span class="l3">KOSKU</span>
                </h2>
                <p class="p1">
                    Pemilik kos juga bisa mengelola kamar, penghuni, dan tagihan
                </p>
                <p class="p2">
                    dari satu tempat, tanpa ribet dan tanpa spreadsheet.
                </p>
            </div>
            <div class="lp-chip rv" style="--d: 0.15s">
                <strong>{{ registeredKosCount ?? '—' }}</strong
                ><span>kos terdaftar di KosKu</span>
            </div>
            <Link
                v-if="inertiaPage.props.auth.user"
                href="/dashboard"
                class="lp-wide rv"
                style="--d: 0.2s"
                >Buka dashboard <span>→</span></Link
            >
            <Link v-else href="/register" class="lp-wide rv" style="--d: 0.2s"
                >Buat akun sekarang <span>→</span></Link
            >
        </section>

        <footer class="lp-foot">
            <span>© KosKu</span
            ><Link v-if="inertiaPage.props.auth.user" href="/dashboard"
                >Dashboard</Link
            ><Link v-else href="/login">Login</Link>
        </footer>
    </main>
</template>

<style scoped>
@import url('https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap');

.lp {
    --accent: #d9623b;
    --ink: #1d1b19;
    --muted: #7a7570;
    --soft: #f6f5f3;
    --line: #ece9e5;
    --peach: #fbe3d6;
    --peach-2: #f4a98a;
    --aurora:
        radial-gradient(
            90% 70% at 8% 6%,
            rgba(244, 169, 138, 0.85) 0%,
            transparent 60%
        ),
        radial-gradient(
            80% 70% at 96% 26%,
            rgba(232, 184, 106, 0.65) 0%,
            transparent 58%
        ),
        radial-gradient(
            95% 80% at 82% 100%,
            rgba(160, 52, 20, 0.95) 0%,
            transparent 62%
        ),
        radial-gradient(
            70% 60% at 0% 92%,
            rgba(229, 116, 75, 0.9) 0%,
            transparent 60%
        ),
        #d9623b;
    max-width: 1320px;
    margin: 0 auto;
    padding: 24px clamp(16px, 2.2vw, 34px) 32px;
    background: #fff;
    color: var(--ink);
    box-shadow: 0 0 0 100vmax #fff;
    clip-path: inset(0 -100vmax);
    font-family:
        'Inter Tight', system-ui, -apple-system, 'Segoe UI', sans-serif;
}
.lp a {
    text-decoration: none;
}
.lp img {
    display: block;
}

@keyframes lp-fade {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
@keyframes lp-rise {
    from {
        opacity: 0;
        transform: translate3d(0, 20px, 0);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
@keyframes lp-zoom {
    from {
        transform: scale(1.07);
    }
    to {
        transform: scale(1);
    }
}

.lp .rv {
    opacity: 0;
    transform: translate3d(0, 24px, 0);
    transition:
        opacity 0.7s ease,
        transform 0.7s cubic-bezier(0.2, 0.7, 0.2, 1);
    transition-delay: var(--d, 0s);
}
.lp .rv.in {
    opacity: 1;
    transform: none;
}

.lp-cta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.8rem 1.5rem;
    border: 0;
    border-radius: 999px;
    background: var(--accent);
    color: #fff;
    font: inherit;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    transition:
        transform 0.15s,
        filter 0.15s;
}
.lp-cta:hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
}

.lp-hero {
    --nw: 400px;
    --nh: 180px;
    --ra: 40px;
    --rb: 90px;
    --rc: 90px;
    position: relative;
    min-height: 540px;
}

.lp-hero-media {
    --m-img:
        linear-gradient(#000, #000), linear-gradient(#000, #000),
        radial-gradient(
            circle var(--ra) at 0 0,
            #000 calc(var(--ra) - 0.5px),
            transparent var(--ra)
        ),
        linear-gradient(#000, #000), linear-gradient(#000, #000),
        radial-gradient(
            circle var(--rc) at 0 0,
            #000 calc(var(--rc) - 0.5px),
            transparent var(--rc)
        ),
        radial-gradient(
            circle var(--rb) at 100% 100%,
            transparent calc(var(--rb) - 0.5px),
            #000 var(--rb)
        );
    --m-pos:
        left 0 top 0, right 0 top 0, right 0 bottom var(--nh), left 0 top 0,
        right var(--nw) top 0, right var(--nw) bottom 0,
        right calc(var(--nw) - var(--rb)) bottom calc(var(--nh) - var(--rb));
    --m-size:
        calc(100% - var(--ra)) calc(100% - var(--nh)),
        var(--ra) calc(100% - var(--nh) - var(--ra)), var(--ra) var(--ra),
        calc(100% - var(--nw) - var(--rc)) 100%,
        var(--rc) calc(100% - var(--rc)), var(--rc) var(--rc),
        var(--rb) var(--rb);
    position: absolute;
    inset: 0;
    overflow: hidden;
    border-radius: 40px;
    background: #121826;
    -webkit-mask-image: var(--m-img);
    mask-image: var(--m-img);
    -webkit-mask-position: var(--m-pos);
    mask-position: var(--m-pos);
    -webkit-mask-size: var(--m-size);
    mask-size: var(--m-size);
    -webkit-mask-repeat: no-repeat;
    mask-repeat: no-repeat;
    animation: lp-fade 0.9s ease both;
}
.lp-hero-media img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: 70% center;
    animation: lp-zoom 1.8s cubic-bezier(0.2, 0.7, 0.2, 1) both;
}
.lp-hero-media::after {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        90deg,
        rgba(12, 16, 26, 0.78) 0%,
        rgba(12, 16, 26, 0.48) 38%,
        rgba(12, 16, 26, 0) 70%
    );
    content: '';
}

.lp-steps {
    --gap: 104px;
    position: absolute;
    z-index: 2;
    top: 96px;
    left: 34px;
    display: flex;
    flex-direction: column;
    gap: var(--gap);
    margin: 0;
    padding: 0;
    list-style: none;
}
.lp-steps li {
    position: relative;
    display: grid;
    width: 38px;
    height: 38px;
    place-items: center;
    border: 1px solid rgba(255, 255, 255, 0.45);
    border-radius: 50%;
    background: #2a2f3b;
    color: #fff;
    font-size: 0.8rem;
    animation: lp-rise 0.6s ease both;
}
.lp-steps li:nth-child(1) {
    animation-delay: 0.5s;
}
.lp-steps li:nth-child(2) {
    animation-delay: 0.62s;
}
.lp-steps li:nth-child(3) {
    animation-delay: 0.74s;
}
.lp-steps li:not(:last-child)::after {
    position: absolute;
    top: 100%;
    left: 50%;
    width: 1px;
    height: var(--gap);
    margin-left: -0.5px;
    background: rgba(255, 255, 255, 0.5);
    content: '';
}
.lp-steps li.on {
    border-color: #fff;
    background: #fff;
    color: var(--ink);
    font-weight: 700;
}

.lp-hero-copy {
    position: relative;
    z-index: 2;
    max-width: 580px;
    padding: 96px 0 0 110px;
    color: #fff;
}
.lp-hero-copy small {
    display: block;
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.76rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    animation: lp-rise 0.7s ease 0.2s both;
}
.lp-hero-copy h1 {
    margin: 14px 0 34px;
    font-size: clamp(2.5rem, 5.2vw, 4rem);
    font-weight: 700;
    line-height: 1.12;
    letter-spacing: -0.035em;
    animation: lp-rise 0.8s ease 0.35s both;
}
.lp-hero-cta {
    display: flex;
    align-items: center;
    gap: 12px;
    animation: lp-rise 0.8s ease 0.5s both;
}
.lp-hero-cta .lp-cta {
    padding: 1rem 1.7rem;
}

.lp-know {
    position: absolute;
    right: 0;
    bottom: 0;
    z-index: 3;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 12px;
    width: var(--nw);
    height: var(--nh);
    padding: 0 14px 0 46px;
    color: var(--ink);
    animation: lp-rise 0.8s ease 0.7s both;
}
.lp-know > strong {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-right: 14px;
    font-size: 1rem;
    font-weight: 700;
}
.lp-know-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 16px;
    border-radius: 26px;
    background: var(--soft);
}
.lp-know-card p {
    margin: 0;
    font-size: 0.7rem;
    line-height: 1.45;
    color: var(--muted);
}
.lp-know-card b {
    display: block;
    color: var(--ink);
    font-size: 0.78rem;
}
.lp-dots {
    display: flex;
    flex-shrink: 0;
}
.lp-dots img {
    width: 38px;
    height: 38px;
    margin-left: -10px;
    border: 0;
    border-radius: 50%;
    background: var(--peach-2);
    object-fit: cover;
}
.lp-dots img:first-child {
    margin-left: 0;
}

.lp-partners {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    padding: 32px 0 8px;
}
.lp-follow {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 7px 8px 7px 18px;
    border: 1px solid var(--line);
    border-radius: 999px;
    color: var(--muted);
    font-size: 0.72rem;
    font-weight: 600;
}
.lp-socials {
    display: flex;
    align-items: center;
}
.lp-socials a {
    position: relative;
    display: block;
    width: 28px;
    height: 28px;
    margin-left: -8px;
    transition: transform 0.2s;
}
.lp-socials a:first-child {
    margin-left: 0;
}
.lp-socials a:hover {
    z-index: 2;
    transform: translateY(-3px);
}
.lp-socials svg {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: 50%;
}
.lp-campus {
    display: inline-flex;
    flex: 1 1 190px;
    align-items: center;
    gap: 9px;
    max-width: 245px;
    min-width: 0;
    color: #a39d96;
    font-size: 0.86rem;
    font-weight: 700;
    line-height: 1.3;
}
.lp-campus img {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
    border-radius: 6px;
    object-fit: contain;
}
.lp-campus svg {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
}
.lp-campus em {
    min-width: 0;
    font-style: normal;
    overflow-wrap: anywhere;
}

.lp-search {
    margin-top: 22px;
    padding: 22px;
    border-radius: 24px;
    background: var(--soft);
}
.lp-search-head {
    margin-bottom: 16px;
}
.lp-search-head h2 {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 700;
    letter-spacing: -0.01em;
}
.lp-search-head p {
    margin: 4px 0 0;
    color: var(--muted);
    font-size: 0.8rem;
}
.lp-search form {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) auto;
    gap: 14px;
    align-items: end;
}
.lp-field {
    display: grid;
    gap: 6px;
    min-width: 0;
    color: var(--muted);
    font-size: 0.76rem;
    font-weight: 600;
}
.lp .lp-field input,
.lp .lp-field select {
    box-sizing: border-box;
    width: 100%;
    height: 48px;
    padding: 0 20px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    color: var(--ink);
    font: inherit;
    font-size: 0.86rem;
    font-weight: 500;
    outline: none;
    box-shadow: none;
    transition:
        border-color 0.15s,
        box-shadow 0.15s;
}
.lp .lp-field input::placeholder {
    color: #a7a29c;
}
.lp .lp-field select {
    appearance: none;
    -webkit-appearance: none;
    padding-right: 44px;
    cursor: pointer;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%237a7570' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 18px center;
}
.lp .lp-field input:focus,
.lp .lp-field select:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(217, 98, 59, 0.14);
}
.lp-actions {
    display: flex;
    gap: 10px;
}
.lp-ghost {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-sizing: border-box;
    height: 48px;
    padding: 0 20px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    color: var(--ink);
    font: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition:
        border-color 0.15s,
        color 0.15s;
}
.lp-ghost svg {
    color: var(--accent);
}
.lp-ghost:hover,
.lp-ghost.on {
    border-color: var(--accent);
    color: var(--accent);
}
.lp-search .lp-cta {
    height: 48px;
    padding: 0 28px;
    white-space: nowrap;
}
.lp-note {
    margin: 12px 0 0;
    color: var(--muted);
    font-size: 0.8rem;
}
.lp-location-error {
    margin: 0 0 14px;
    padding: 10px 14px;
    border-radius: 12px;
    background: #fdf0d8;
    color: #8a5a17;
    font-size: 0.82rem;
}

.lp-section {
    padding: 64px 0 0;
}
#populer.lp-section {
    padding-top: 34px;
}
.lp-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    margin-bottom: 20px;
}
.lp-head h2,
.lp-flow h2 {
    margin: 0;
    font-size: 2rem;
    font-weight: 700;
    letter-spacing: -0.02em;
}
.lp-head p,
.lp-flow > p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 0.8rem;
}
.lp-arrows {
    display: flex;
    gap: 12px;
}
.lp-arrows button {
    width: 48px;
    height: 48px;
    border: 0;
    border-radius: 50%;
    background: #f3f1ee;
    font-size: 1.4rem;
    cursor: pointer;
    transition: transform 0.15s;
}
.lp-arrows button:hover {
    transform: scale(1.06);
}
.lp-arrows .dark {
    background: var(--ink);
    color: #fff;
}
.lp-cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
}
.lp-pager {
    display: flex;
    justify-content: center;
    gap: 8px;
    margin-top: 28px;
}
.lp-bar {
    width: 22px;
    height: 4px;
    padding: 0;
    border: 0;
    border-radius: 2px;
    background: #e3dfda;
    cursor: pointer;
    transition:
        width 0.3s ease,
        background 0.3s ease;
}
.lp-bar:hover {
    background: #cfc9c2;
}
.lp-bar.on {
    width: 46px;
    background: var(--accent);
}
.lp-empty {
    grid-column: 1 / -1;
    padding: 40px 0;
    color: var(--muted);
    text-align: center;
}

.lp-flow {
    text-align: center;
}
.lp-flow-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    align-items: end;
    gap: 14px;
    margin-top: 30px;
    text-align: left;
}
.lp-flow-card {
    position: relative;
    display: flex;
    min-height: 220px;
    flex-direction: column;
    justify-content: space-between;
    gap: 14px;
    padding: 22px 24px;
    overflow: hidden;
    border-radius: 22px;
    background: var(--soft);
}
.lp-flow-card h3 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 700;
    line-height: 1.25;
}
.lp-flow-card p {
    margin: 8px 0 0;
    color: var(--muted);
    font-size: 0.78rem;
    line-height: 1.6;
}

.lp-flow-card > :not(.lp-bg-icon) {
    position: relative;
    z-index: 1;
}
.lp-bg-icon {
    position: absolute;
    z-index: 0;
    top: -18px;
    right: -18px;
    width: 58%;
    height: auto;
    color: var(--accent);
    opacity: 0.13;
    pointer-events: none;
}
.lp-flow-card.hot {
    position: relative;
    min-height: 280px;
    overflow: hidden;
    border-radius: 22px;
    color: #fff;
    background: var(--aurora);
}
.lp-flow-card.hot > * {
    position: relative;
    z-index: 1;
}
.lp-flow-card.hot p {
    color: rgba(255, 255, 255, 0.92);
}
.lp-flow-card.hot a {
    color: #fff;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.05em;
}
.lp-flow-card.hot > .lp-hot-icon {
    position: absolute;
    z-index: 0;
    top: -22px;
    right: -22px;
    width: 74%;
    height: auto;
    color: #fff;
    opacity: 0.22;
    pointer-events: none;
}

.lp-ico {
    --bg: #fff;
    display: grid;
    width: 52px;
    height: 52px;
    place-items: center;
    border-radius: 50%;
    background: var(--bg);
    color: var(--accent);
}
.lp-ico.solid {
    --bg: var(--accent);
    color: #fff;
}

.lp-big {
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 0 32px;
    align-items: stretch;
}
.lp-big-photo {
    grid-row: 1;
    height: 380px;
    overflow: hidden;
    border-radius: 24px 24px 0 0;
    background: linear-gradient(145deg, var(--peach), #e5744b);
}
.lp-big-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.lp-big-copy {
    display: grid;
    grid-template-columns: 1fr auto;
    grid-template-rows: auto auto auto;
    align-content: center;
    gap: 4px 20px;
}
.lp-big-copy h2 {
    display: contents;
    margin: 0;
    font-size: clamp(2rem, 4.4vw, 3.7rem);
    font-weight: 600;
    line-height: 1.12;
    letter-spacing: -0.025em;
}
.lp-big-copy h2 span {
    white-space: nowrap;
    font-size: clamp(2rem, 4.4vw, 3.7rem);
    line-height: 1.12;
    letter-spacing: -0.025em;
}
.lp-big-copy .l1 {
    grid-column: 1;
    grid-row: 1;
}
.lp-big-copy .l2 {
    grid-column: 1 / -1;
    grid-row: 2;
}
.lp-big-copy .l3 {
    grid-column: 2;
    grid-row: 3;
    justify-self: end;
    font-weight: 800;
}
.lp-big-copy p {
    margin: 0;
    max-width: 220px;
    color: var(--muted);
    font-size: 0.72rem;
    line-height: 1.5;
}
.lp-big-copy .p1 {
    grid-column: 2;
    grid-row: 1;
    align-self: start;
}
.lp-big-copy .p2 {
    grid-column: 1;
    grid-row: 3;
    align-self: end;
    max-width: 200px;
}
.lp-chip {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 22px;
    border-radius: 0 0 24px 24px;
    background: var(--soft);
}
.lp-chip strong {
    color: var(--accent);
    font-size: 2rem;
    font-weight: 700;
}
.lp-chip span {
    color: var(--muted);
    font-size: 0.78rem;
}
.lp-wide {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 14px;
    border-radius: 28px;
    background: var(--aurora);
    color: #fff;
    font-size: 1.4rem;
    font-weight: 600;
}

.lp-foot {
    display: flex;
    justify-content: space-between;
    margin-top: 48px;
    padding-top: 18px;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 0.8rem;
}

.lp-cta,
.lp-ghost,
.lp-hero-copy small,
.lp-follow span,
.lp-know > strong,
.lp-flow-card.hot a {
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 600;
}
.lp-cta,
.lp-ghost {
    font-size: 0.78rem;
}
.lp-know > strong {
    font-size: 0.85rem;
}
.lp h1,
.lp h2 {
    font-weight: 500;
    letter-spacing: -0.04em;
}
.lp h3 {
    font-weight: 600;
    letter-spacing: -0.02em;
}
.lp-big-copy h2 span {
    letter-spacing: -0.04em;
}

@media (prefers-reduced-motion: reduce) {
    .lp *,
    .lp *::before,
    .lp *::after {
        animation: none !important;
        transition: none !important;
    }
    .lp .rv {
        opacity: 1;
        transform: none;
    }
}

@media (max-width: 900px) {
    .lp {
        padding: 16px;
    }
    .lp-hero {
        display: flex;
        min-height: 520px;
        flex-direction: column;
    }
    .lp-hero-media {
        -webkit-mask-image: none;
        mask-image: none;
    }
    .lp-hero-media::after {
        background: linear-gradient(
            180deg,
            rgba(12, 16, 26, 0.7) 0%,
            rgba(12, 16, 26, 0.2) 70%
        );
    }
    .lp-hero-copy {
        padding: 56px 20px 0 70px;
    }
    .lp-steps {
        --gap: 84px;
        top: 60px;
        left: 22px;
    }
    .lp-know {
        position: relative;
        width: auto;
        height: auto;
        margin: auto 16px 16px;
        padding: 18px;
        border-radius: 28px;
        background: #fff;
    }
    .lp-search {
        padding: 20px;
    }
    .lp-search form,
    .lp-cards,
    .lp-flow-row,
    .lp-big {
        grid-template-columns: 1fr;
    }
    .lp-actions {
        flex-direction: column;
    }
    .lp-flow-card {
        min-height: 190px;
    }
    .lp-flow-card.hot {
        min-height: 240px;
    }
    .lp-big-photo {
        height: 300px;
    }
    .lp-big-copy {
        margin: 20px 0;
    }
    .lp-chip {
        margin-bottom: 12px;
    }
    .lp-wide {
        padding: 22px;
        font-size: 1.2rem;
    }
}

@media (max-width: 620px) {
}
</style>
