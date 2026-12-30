<script setup lang="ts">
import { ChartColumn } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import { computed, ref } from 'vue';

const props = defineProps<{ judul: string; data: { label: string; a: number; b?: number; tanggal?: string; panjang?: string }[]; nama: [string, string?]; uang?: boolean }>();
// Dropdown harian/bulanan untuk data harian.
const hari = (t: string) => new Date(`${t}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
const lengkap = (t: string) => new Date(`${t}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
const bisaBulanan = computed(() => !!props.data[0]?.tanggal);
const mode = ref<'harian' | 'bulanan'>('harian');
const baris = computed(() => {
    if (!bisaBulanan.value || mode.value === 'harian') return props.data.map((d) => (d.tanggal ? { ...d, label: hari(d.tanggal), panjang: lengkap(d.tanggal) } : d));
    const bulan = new Map<string, { label: string; panjang: string; a: number; b: number }>();
    for (const d of props.data) {
        const kunci = d.tanggal!.slice(0, 7);
        const isi = bulan.get(kunci) ?? { label: new Date(`${kunci}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'short', year: '2-digit' }), panjang: new Date(`${kunci}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }), a: 0, b: 0 };
        isi.a += d.a;
        isi.b += d.b ?? 0;
        bulan.set(kunci, isi);
    }
    return [...bulan.values()];
});
const maks = computed(() => Math.max(1, ...baris.value.flatMap((d) => [d.a, d.b ?? 0])));
const puncak = computed(() => Math.ceil(maks.value / 4) * 4);
const hover = ref<number | null>(null);
const tip = ref({ x: 0, y: 0, flip: false });
function track(event: MouseEvent) {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const x = event.clientX - box.left;
    hover.value = Math.max(0, Math.min(baris.value.length - 1, Math.floor((x / box.width) * baris.value.length)));
    tip.value = { x, y: event.clientY - box.top, flip: x > box.width / 2 };
}
const angka = (n: number) => (props.uang ? 'Rp ' : '') + n.toLocaleString('id-ID');
</script>

<template>
    <section class="rounded-xl border bg-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold">{{ judul }}</h2>
                <p class="mt-1 flex gap-4 text-xs text-muted-foreground">
                <span v-for="(n, i) in nama.filter(Boolean)" :key="i" class="flex items-center gap-1.5"><i class="size-2 rounded-full" :class="i ? 'bg-foreground' : 'bg-primary'" />{{ n }}</span>
                </p>
            </div>
            <div class="flex items-center gap-4">
                <select v-if="bisaBulanan" v-model="mode" data-slot="select" aria-label="Periode grafik" class="h-9 w-32 rounded-full border bg-card pl-3 text-sm" @change="hover = null">
                    <option value="harian">Harian</option>
                    <option value="bulanan">Bulanan</option>
                </select>
            </div>
        </div>
        <div v-if="!baris.length" class="py-8 text-center text-sm text-muted-foreground"><DataKosong :ikon="ChartColumn">Belum ada data.</DataKosong></div>
        <div v-else class="mt-4 flex gap-2">
            <div class="relative mt-2 h-64 shrink-0 text-right text-xs text-muted-foreground" :class="uang ? 'w-24' : 'w-8'">
                <span v-for="i in 5" :key="i" class="absolute right-0 translate-y-1/2" :style="{ bottom: `${(i - 1) * 25}%` }">{{ angka((puncak / 4) * (i - 1)) }}</span>
            </div>
            <div class="min-w-0 flex-1 overflow-x-auto pt-2">
            <div :style="{ minWidth: `${baris.length * 3.25}rem` }">
            <div class="relative flex h-64 border-b" @mousemove="track" @mouseleave="hover = null">
                <span v-for="i in 4" :key="`garis-${i}`" class="pointer-events-none absolute inset-x-0 border-t" :style="{ bottom: `${i * 25}%` }" />
                <div v-for="(d, i) in baris" :key="i" class="relative flex h-full min-w-0 flex-1 items-end justify-center gap-px rounded-md px-px sm:gap-1" :class="{ 'bg-muted/50': hover === i }">
                    <div class="w-full max-w-7 rounded-t-md bg-primary" :style="{ height: `${(d.a / puncak) * 100}%` }" />
                    <div v-if="nama[1]" class="w-full max-w-7 rounded-t-md bg-foreground" :style="{ height: `${((d.b ?? 0) / puncak) * 100}%` }" />
                </div>
                <div v-if="hover !== null && baris[hover]" :style="{ left: `${tip.x}px`, top: `${tip.y}px`, transform: `translate(${tip.flip ? 'calc(-100% - 12px)' : '12px'}, -50%)` }" class="pointer-events-none absolute z-10 rounded-lg border bg-card px-3 py-2 text-xs whitespace-nowrap text-muted-foreground shadow-sm">
                    <strong class="text-foreground">{{ baris[hover].panjang ?? baris[hover].label }}</strong>
                    <p>{{ nama[0] }}: {{ angka(baris[hover].a) }}</p>
                    <p v-if="nama[1]">{{ nama[1] }}: {{ angka(baris[hover].b ?? 0) }}</p>
                </div>
            </div>
            <div class="mt-1 flex text-xs text-muted-foreground">
                <span v-for="(d, i) in baris" :key="i" class="flex min-w-0 flex-1 justify-center whitespace-nowrap">{{ d.label }}</span>
            </div>
            </div>
            </div>
        </div>
    </section>
</template>
