<script setup lang="ts">
import Kalender from '@/components/Kalender.vue';
import Bintang from '@/components/kosku/Bintang.vue';
import Flash from '@/components/kosku/Flash.vue';
import { Link } from '@inertiajs/vue3';
import { AlertTriangle, BedDouble, Wallet } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import AreaChart from '@/components/kosku/AreaChart.vue';
import Greeting from '@/components/kosku/Greeting.vue';
import PromoCard from '@/components/kosku/PromoCard.vue';
import { sessionApi } from '@/services/sessionApi';

type Summary = {
    rooms_total: number; rooms_occupied: number; expected_this_month: number; collected_this_month: number;
    overdue_count: number; pending_payments: number; pending_invoices: number; pending_adjustments: number;
    pending_requests: number; expiring_soon: number;
    monthly: Array<{ period: string; expected: number; collected: number }>;
};
type Daily = { series: Array<{ label: string; income: number }>; events: string[] };

const props = defineProps<{ kosId: number; role: string; summary: Summary; ratings: Record<string, number> }>();

const range = ref<'6m' | '7' | '30'>('6m');
const daily = ref<Daily | null>(null);
const error = ref('');
const card = 'rounded-3xl border bg-card p-5';
const ulasan = computed(() => {
    const rows = [5, 4, 3, 2, 1].map((star) => ({ star, count: Number(props.ratings[star] ?? 0) }));
    const total = rows.reduce((sum, r) => sum + r.count, 0);
    const average = total ? rows.reduce((sum, r) => sum + r.star * r.count, 0) / total : 0;
    return { rows, total, average };
});
const rupiah = (value: number) => `Rp${value.toLocaleString('id-ID')}`;

async function load() {
    try {
        daily.value = await sessionApi.get(`/dashboard?days=${range.value === '30' ? 30 : 7}&kos=${props.kosId}`);
        error.value = '';
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Grafik tidak dapat dimuat. Silakan coba kembali.';
    }
}

const chart = computed(() => {
    if (range.value === '6m') {
        return {
            panjang: props.summary.monthly.map((m) => new Date(`${m.period}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })),
            labels: props.summary.monthly.map((m) => new Date(`${m.period}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'short' })),
            series: [
                { name: 'Tagihan', color: '#a8a29e', values: props.summary.monthly.map((m) => m.expected) },
                { name: 'Terkumpul', color: '#d9623b', values: props.summary.monthly.map((m) => m.collected) },
            ],
        };
    }
    const rows = daily.value?.series ?? [];
    return { labels: rows.map((r) => r.label), series: [{ name: 'Terkumpul', color: '#d9623b', values: rows.map((r) => r.income) }] };
});
const total = computed(() => chart.value.series.at(-1)!.values.reduce((sum, v) => sum + v, 0));
const occupancy = computed(() => (props.summary.rooms_total ? Math.round((props.summary.rooms_occupied / props.summary.rooms_total) * 100) : 0));

const actions = computed(() => [
    { label: 'Pembayaran perlu dikonfirmasi', count: props.summary.pending_payments, path: 'billing' },
    { label: 'Tagihan perlu ditindaklanjuti', count: props.summary.pending_invoices, path: 'billing' },
    { label: 'Pengajuan sewa', count: props.summary.pending_requests, path: 'approvals' },
    { label: 'Keringanan tagihan', count: props.summary.pending_adjustments, path: 'approvals' },
    { label: 'Sewa berakhir dalam 30 hari', count: props.summary.expiring_soon, path: 'tenancies' },
]);


const promo = computed(() =>
    props.role === 'owner'
        ? { title: 'Kamar masih kosong?', text: 'Promosikan kos supaya lebih sering dilihat.', action: 'Promosikan', href: `/properties/${props.kosId}/promotion` }
        : { title: 'Ada info baru?', text: 'Kirim pengumuman ke semua penghuni.', action: 'Buat pengumuman', href: `/properties/${props.kosId}/announcements` },
);

const generating = ref(false);
const message = ref('');
async function generateInvoices() {
    generating.value = true;
    message.value = '';
    try {
        const result = await sessionApi.post(`/kos/${props.kosId}/invoices/generate`, { period: new Date().toLocaleDateString('sv-SE').slice(0, 7) });
        message.value = result.created ? `${result.created} tagihan baru berhasil dibuat.` : 'Seluruh tagihan bulan ini telah tersedia.';
    } catch (exception) {
        message.value = exception instanceof Error ? exception.message : 'Tagihan tidak dapat dibuat. Silakan coba kembali.';
    } finally {
        generating.value = false;
    }
}

watch(range, (value) => value !== '6m' && load());
onMounted(load);
</script>

<template>
    <section class="space-y-4">
        <Greeting />
        <Flash v-model="error" tone="bad" />
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="flex min-w-0 flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-4">
                    <article class="rounded-3xl bg-primary p-5 text-primary-foreground sm:col-span-2">
                        <p class="flex items-center gap-2 text-sm"><Wallet class="size-4" /> Pendapatan bulan ini</p>
                        <p class="mt-4 text-3xl font-bold break-words">{{ rupiah(summary.collected_this_month) }}</p>
                        <p class="mt-1 text-sm opacity-85">dari tagihan {{ rupiah(summary.expected_this_month) }}</p>
                    </article>
                    <article :class="card">
                        <p class="flex items-center gap-2 text-sm"><BedDouble class="size-4" /> Kamar terisi</p>
                        <p class="mt-4 text-3xl font-bold">{{ summary.rooms_occupied }}/{{ summary.rooms_total }}</p>
                        <div class="mt-2 h-1.5 rounded-full bg-muted"><div class="h-full rounded-full bg-primary" :style="{ width: `${occupancy}%` }"></div></div>
                    </article>
                    <article :class="card">
                        <p class="flex items-center gap-2 text-sm"><AlertTriangle class="size-4" /> Terlambat</p>
                        <p class="mt-4 text-3xl font-bold" :class="{ 'text-destructive': summary.overdue_count }">{{ summary.overdue_count }}</p>
                        <p class="text-sm text-muted-foreground">tagihan</p>
                    </article>
                </div>

                <article :class="card" class="flex flex-1 flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">Pemasukan</h3>
                            <p class="text-2xl font-bold">{{ rupiah(total) }}</p>
                        </div>
                        <select v-model="range" data-slot="select" aria-label="Rentang waktu" class="h-9 w-32 shrink-0 rounded-full border bg-card pl-3 text-sm">
                            <option value="6m">6 bulan</option>
                            <option value="7">7 hari</option>
                            <option value="30">30 hari</option>
                        </select>
                    </div>
                    <div class="my-3 flex gap-4 text-xs">
                        <span v-for="s in chart.series" :key="s.name" class="flex items-center gap-1.5"><svg viewBox="0 0 24 12" class="h-3 w-6" fill="none" :stroke="s.color" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 10 8 3l6 6 8-7" /></svg>{{ s.name }}</span>
                    </div>
                    <AreaChart :labels="chart.labels" :panjang="chart.panjang" :series="chart.series" />
                </article>
        <article :class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="font-semibold">Perlu tindakan</h3>
                <button type="button" :disabled="generating" class="rounded-full border px-4 py-2 text-sm disabled:opacity-50" @click="generateInvoices">
                    {{ generating ? 'Memproses…' : 'Lengkapi tagihan bulan ini' }}
                </button>
            </div>
            <Flash v-model="message" />
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Link v-for="item in actions" :key="item.label" :href="`/properties/${kosId}/${item.path}`" class="rounded-2xl bg-muted p-4 hover:ring-1 hover:ring-primary">
                    <strong class="block text-2xl">{{ item.count }}</strong>
                    <span class="text-sm text-muted-foreground">{{ item.label }}</span>
                </Link>
            </div>
        </article>
            </div>

            <div class="flex flex-col gap-4">
        <article :class="card">
            <h3 class="font-semibold">Ulasan penghuni</h3>
            <div class="mt-3 flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <p class="text-3xl font-bold">{{ ulasan.average.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) }}</p>
                    <div class="flex gap-0.5 text-base" role="img" :aria-label="`${ulasan.average.toFixed(1)} dari 5 bintang`">
                        <Bintang v-for="n in 5" :key="n" :class="n <= Math.round(ulasan.average) ? 'text-amber-500' : 'text-muted-foreground/30'" />
                    </div>
                    <p class="ml-auto text-sm text-muted-foreground">{{ ulasan.total }} ulasan</p>
                </div>
                <ul class="space-y-2">
                    <li v-for="r in ulasan.rows" :key="r.star" class="flex items-center gap-3 text-sm">
                        <span class="w-8 shrink-0">{{ r.star }} <Bintang class="inline align-[-0.125em]" /></span>
                        <div class="h-2 flex-1 rounded-full bg-muted"><div class="h-full rounded-full bg-primary" :style="{ width: `${ulasan.total ? (r.count / ulasan.total) * 100 : 0}%` }"></div></div>
                        <span class="w-8 shrink-0 text-right text-muted-foreground">{{ r.count }}</span>
                    </li>
                </ul>
            </div>
        </article>
                <Kalender />
                <PromoCard v-bind="promo" />
            </div>
        </div>

    </section>
</template>


