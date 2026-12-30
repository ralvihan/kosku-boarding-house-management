<script setup lang="ts">
import Kalender from '@/components/Kalender.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AreaChart from '@/components/kosku/AreaChart.vue';
import { BadgeCheck, Building2, Clock, DoorOpen, Eye, MapPin, Megaphone, UserCheck, Users } from '@lucide/vue';
import AdminNav from '@/components/AdminNav.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';

const props = defineProps<{
    acara: string[];
    trend: Array<{ period: string; status: Record<string, number> }>;
    overview: {
        status: Record<string, number>;
        users: number;
        residents: number;
        rooms: number;
        rooms_free: number;
        pending_promotions: number;
        months: Array<{ label: string; total: number }>;
        cities: Array<{ city: string; total: number }>;
        latest: Array<{ id: number; name: string; city: string; status: string }>;
    };
}>();
const range = ref(6);
const garis = [['verified', 'Terverifikasi', '#1f8a5b'], ['pending', 'Menunggu', '#d97706'], ['suspended', 'Ditangguhkan', '#64748b'], ['rejected', 'Ditolak', '#dc2626'], ['inactive', 'Dinonaktifkan', '#7c3aed']];
const chart = computed(() => {
    const data = props.trend.slice(-range.value);
    const nama = (p: string, month: 'short' | 'long') => new Date(`${p}-01T00:00:00`).toLocaleDateString('id-ID', { month, year: month === 'long' ? 'numeric' : undefined });
    return {
        labels: data.map((d) => nama(d.period, 'short')),
        panjang: data.map((d) => nama(d.period, 'long')),
        series: garis.map(([key, name, color]) => ({ name, color, values: data.map((d) => d.status[key] ?? 0) })),
    };
});
const card = 'rounded-3xl border bg-card p-5';
const judul = 'flex items-center gap-2 text-sm text-muted-foreground';
</script>

<template>
    <Head title="Dashboard Admin" />

    <main class="mx-auto w-full max-w-none space-y-4 p-4 md:p-8">
        <AdminNav />
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article class="flex flex-col rounded-3xl bg-primary p-5 text-primary-foreground sm:col-span-2 lg:row-span-2">
                <p class="flex items-center gap-2 text-sm"><Clock class="size-4" />Pengajuan kos menunggu tinjauan</p>
                <p class="flex flex-1 items-center py-2 text-7xl font-bold">{{ overview.status.pending }}</p>
                <Link href="/admin/property-applications" class="block rounded-full bg-card px-5 py-2 text-center text-sm font-semibold text-foreground">Tinjau sekarang</Link>
            </article>
            <article :class="card"><p :class="judul"><BadgeCheck class="size-4" />Kos terverifikasi</p><p class="text-3xl font-bold">{{ overview.status.verified }}</p></article>
            <article :class="card"><p :class="judul"><Users class="size-4" />Akun terdaftar</p><p class="text-3xl font-bold">{{ overview.users }}</p></article>
            <article :class="card"><p :class="judul"><UserCheck class="size-4" />Penghuni aktif</p><p class="text-3xl font-bold">{{ overview.residents }}</p></article>
            <article :class="card"><p :class="judul"><DoorOpen class="size-4" />Kamar tersedia</p><p class="text-3xl font-bold">{{ overview.rooms_free }} / {{ overview.rooms }}</p></article>

            <div class="grid gap-4 sm:col-span-2 lg:col-span-4 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <article :class="card" class="min-w-0">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-semibold"><Building2 class="size-4" />Pendaftaran kos per status</h2>
                    <select v-model="range" data-slot="select" aria-label="Rentang waktu" class="h-9 w-32 shrink-0 rounded-full border bg-card pl-3 text-sm">
                        <option :value="6">6 bulan</option>
                        <option :value="12">12 bulan</option>
                    </select>
                </div>
                <div class="my-3 flex flex-wrap gap-4 text-xs">
                    <span v-for="g in garis" :key="g[0]" class="flex items-center gap-1.5"><svg viewBox="0 0 24 12" class="h-3 w-6" fill="none" :stroke="g[2]" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 10 8 3l6 6 8-7" /></svg>{{ g[1] }}</span>
                </div>
                <AreaChart :labels="chart.labels" :panjang="chart.panjang" :series="chart.series" :format="(n: number) => `${n} kos`" />
            </article>
            <Kalender :acara="acara" />
            </div>

            <div class="grid gap-4 sm:col-span-2 lg:col-span-4 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <article :class="card" class="min-w-0">
                <h2 class="flex items-center gap-2 font-semibold"><Building2 class="size-4" />Kos terbaru</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-muted-foreground">
                            <tr><th class="py-2">Nama kos</th><th>Kota</th><th>Status</th><th class="text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="kos in overview.latest" :key="kos.id">
                                <td class="py-2 font-semibold">{{ kos.name }}</td>
                                <td>{{ kos.city }}</td>
                                <td><StatusBadge :status="kos.status" /></td>
                                <td class="text-right"><Link :href="`/admin/properties/${kos.id}`" class="inline-flex p-2" :aria-label="`Lihat ${kos.name}`"><Eye class="size-4" /></Link></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </article>
            <article :class="card" class="flex flex-col">
                <h2 class="flex items-center gap-2 font-semibold"><MapPin class="size-4" />Kota terbanyak</h2>
                <ul class="mt-2 flex flex-1 flex-col divide-y text-sm">
                    <li v-for="row in overview.cities" :key="row.city" class="flex flex-1 items-center justify-between py-1"><span>{{ row.city }}</span><strong>{{ row.total }}</strong></li>
                </ul>
                <Link href="/admin/promotions" class="mt-4 block rounded-full border px-5 py-2 text-center text-sm font-semibold">{{ overview.pending_promotions }} promosi menunggu verifikasi</Link>
            </article>
            </div>
        </div>
    </main>
</template>
