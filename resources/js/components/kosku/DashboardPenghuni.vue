<script setup lang="ts">
import DataKosong from '@/components/kosku/DataKosong.vue';
import Greeting from '@/components/kosku/Greeting.vue';
import Kalender from '@/components/Kalender.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BedDouble, CalendarDays, ReceiptText, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import AreaChart from '@/components/kosku/AreaChart.vue';
import { nada } from '@/lib/status';
import { periode, tanggal } from '@/lib/waktu';
import { rupiah } from '@/services/format';

type Tagihan = { period: string; amount: number; reduced: number; paid: number; remaining: number; effective_due: string; status: string };
const props = defineProps<{
    sewa: { room_number: string; room_type_name?: string | null; billing_cycle: string; start_date: string; end_date: string | null; due_day: number; monthly_price: number; deposit_amount: number };
    tipe: string | null;
    tagihan: Tagihan[];
    pembayaran: Array<{ id: number; period: string; amount: number; method: string; status: string; created_at: string }>;
}>();

const tahun = String(new Date().getFullYear());
const rentang = ref(6);
const card = 'rounded-3xl border bg-card p-5';
const sah = computed(() => props.pembayaran.filter((p) => p.status === 'confirmed'));
const jumlah = (list: number[]) => list.reduce((total, n) => total + n, 0);
const tahunIni = computed(() => jumlah(sah.value.filter((p) => p.created_at.startsWith(tahun)).map((p) => p.amount)));
const semua = computed(() => jumlah(sah.value.map((p) => p.amount)));
const terbuka = computed(() => props.tagihan.filter((t) => t.remaining > 0 && !['waived', 'cancelled'].includes(t.status))
    .sort((a, b) => a.effective_due.localeCompare(b.effective_due)));
const bulanan = computed(() => [...props.tagihan].filter((t) => t.status !== 'cancelled')
    .sort((a, b) => a.period.localeCompare(b.period)).slice(-rentang.value));
const panjang = computed(() => bulanan.value.map((t) => new Date(`${t.period.slice(0, 7)}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })));
const labels = computed(() => bulanan.value.map((t) => new Date(`${t.period.slice(0, 7)}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'short' })));
const series = computed(() => [
    { name: 'Tagihan', color: '#a8a29e', values: bulanan.value.map((t) => t.amount - t.reduced) },
    { name: 'Dibayar', color: '#d9623b', values: bulanan.value.map((t) => t.paid) },
]);
const terakhir = computed(() => [...props.pembayaran].sort((a, b) => b.created_at.localeCompare(a.created_at)).slice(0, 4));
const riwayat = computed(() => `/properties/${(usePage().props.currentKos as { slug: string } | null)?.slug}/my-tenancy/payments`);
const statusBayar: Record<string, string> = { pending: 'Menunggu', confirmed: 'Terkonfirmasi', rejected: 'Ditolak' };
const siklus: Record<string, string> = { daily: 'Harian', weekly: 'Mingguan', monthly: 'Bulanan', yearly: 'Tahunan' };
const rincian = computed(() => [
    ['Tipe kamar', props.sewa.room_type_name || props.tipe || '-'],
    ['Periode bayar', siklus[props.sewa.billing_cycle] ?? '-'],
    ['Harga sewa', rupiah(props.sewa.monthly_price)],
    ['Deposit', rupiah(props.sewa.deposit_amount)],
    ['Mulai', tanggal(props.sewa.start_date)],
    ['Berakhir', props.sewa.end_date ? tanggal(props.sewa.end_date) : 'Lanjut otomatis'],
    ['Jatuh tempo', `Tanggal ${props.sewa.due_day}`],
    ['Nomor kamar', props.sewa.room_number],
]);
</script>

<template>
    <section class="space-y-4">
        <Greeting />
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="flex min-w-0 flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-4">
                    <article class="rounded-3xl bg-primary p-5 text-primary-foreground sm:col-span-2">
                        <p class="flex items-center gap-2 text-sm"><Wallet class="size-4" /> Dibayar tahun {{ tahun }}</p>
                        <p class="mt-4 text-3xl font-bold break-words">{{ rupiah(tahunIni) }}</p>
                        <p class="mt-1 text-sm opacity-85">total selama menyewa {{ rupiah(semua) }}</p>
                    </article>
                    <article :class="card">
                        <p class="flex items-center gap-2 text-sm"><BedDouble class="size-4" /> Kamar</p>
                        <p class="mt-4 text-3xl font-bold">{{ sewa.room_number }}</p>
                        <p class="text-sm text-muted-foreground">{{ sewa.room_type_name || tipe || '-' }}</p>
                    </article>
                    <article :class="card">
                        <p class="flex items-center gap-2 text-sm"><ReceiptText class="size-4" /> Belum lunas</p>
                        <p class="mt-4 text-3xl font-bold" :class="{ 'text-destructive': terbuka.length }">{{ terbuka.length }}</p>
                        <p class="text-sm text-muted-foreground">{{ rupiah(jumlah(terbuka.map((t) => t.remaining))) }}</p>
                    </article>
                </div>
                <article :class="card" class="flex flex-1 flex-col">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-semibold">Pengeluaran sewa</h3>
                        <select v-model.number="rentang" data-slot="select" aria-label="Rentang waktu" class="h-9 w-32 shrink-0 rounded-full border bg-card pl-3 text-sm">
                            <option :value="6">6 bulan</option>
                            <option :value="12">12 bulan</option>
                        </select>
                    </div>
                    <div class="my-3 flex gap-4 text-xs">
                        <span v-for="s in series" :key="s.name" class="flex items-center gap-1.5"><svg viewBox="0 0 24 12" class="h-3 w-6" fill="none" :stroke="s.color" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 10 8 3l6 6 8-7" /></svg>{{ s.name }}</span>
                    </div>
                    <AreaChart v-if="bulanan.length" :labels="labels" :panjang="panjang" :series="series" />
                    <div v-else class="flex flex-1 items-center justify-center py-12 text-center text-sm text-muted-foreground"><DataKosong :ikon="ReceiptText">Belum ada tagihan.</DataKosong></div>
                </article>
                <article :class="card">
                    <h3 class="font-semibold">Detail sewa</h3>
                    <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div v-for="[label, nilai] in rincian" :key="label" class="rounded-2xl bg-muted p-4">
                            <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                            <dd class="mt-1 font-semibold break-words">{{ nilai }}</dd>
                        </div>
                    </dl>
                </article>
            </div>
            <div class="flex flex-col gap-4">
                <article :class="card">
                    <p class="flex items-center gap-2 text-sm"><CalendarDays class="size-4" /> Tagihan terdekat</p>
                    <template v-if="terbuka.length">
                        <p class="mt-4 text-2xl font-bold">{{ rupiah(terbuka[0].remaining) }}</p>
                        <p class="text-sm text-muted-foreground">{{ periode(terbuka[0].period) }} · jatuh tempo {{ tanggal(terbuka[0].effective_due) }}</p>
                    </template>
                    <p v-else class="mt-4 font-semibold">Semua tagihan lunas</p>
                </article>
                <Kalender :tanda="terbuka.map((t) => t.effective_due)" />
                <article :class="card" class="flex flex-1 flex-col">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-semibold">Pembayaran terakhir</h3>
                        <Link :href="riwayat" class="text-sm text-primary hover:underline">Lihat semua</Link>
                    </div>
                    <ul v-if="terakhir.length" class="mt-3 divide-y text-sm">
                        <li v-for="p in terakhir" :key="p.id" class="flex items-center justify-between gap-3 py-3">
                            <div>
                                <p class="font-semibold">{{ rupiah(p.amount) }}</p>
                                <p class="text-muted-foreground">{{ periode(p.period) }} · {{ p.method === 'cash' ? 'Tunai' : 'Transfer' }}</p>
                            </div>
                            <span class="badge" :class="nada(p.status)">{{ statusBayar[p.status] ?? p.status }}</span>
                        </li>
                    </ul>
                    <div v-else class="flex flex-1 items-center justify-center py-6 text-center text-sm text-muted-foreground"><DataKosong :ikon="Wallet">Belum ada pembayaran.</DataKosong></div>
                </article>
            </div>
        </div>
    </section>
</template>
