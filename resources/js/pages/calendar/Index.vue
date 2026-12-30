<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';

type Acara = { id: number; title: string; date: string; time: string | null; note: string | null };
const props = defineProps<{ events: Acara[]; dues: string[] }>();

const iso = (d: Date) => d.toLocaleDateString('sv-SE');
const awalParam = new URLSearchParams(window.location.search).get('date');
const awal = awalParam && !Number.isNaN(Date.parse(awalParam)) ? new Date(`${awalParam}T00:00:00`) : new Date();
const pilih = ref(awal);
const geser = (n: number) => (pilih.value = new Date(pilih.value.getFullYear(), pilih.value.getMonth(), pilih.value.getDate() + n));
const minggu = computed(() => {
    const senin = pilih.value.getDate() - ((pilih.value.getDay() + 6) % 7);
    return Array.from({ length: 7 }, (_, i) => {
        const d = new Date(pilih.value.getFullYear(), pilih.value.getMonth(), senin + i);
        const key = iso(d);
        return {
            key,
            angka: String(d.getDate()).padStart(2, '0'),
            nama: d.toLocaleDateString('id-ID', { weekday: 'short' }),
            aktif: key === iso(pilih.value),
            acara: props.events.filter((e) => e.date.slice(0, 10) === key),
            tempo: props.dues.some((t) => t.slice(0, 10) === key),
        };
    });
});
// Warna acak tapi tetap: acara yang sama selalu berwarna sama.
const warna = (id: number) => (((id * 2654435761) >>> 0) >>> 31 ? 'bg-primary text-primary-foreground' : 'bg-foreground text-background');
</script>

<template>
    <Head title="Kalender" />
    <main class="h-auto w-full shrink-0 space-y-4 p-4 md:p-8">
        <div class="flex justify-end">
            <Link href="/calendar/create" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Tambah acara</Link>
        </div>
        <section class="h-fit shrink-0 rounded-3xl border bg-card">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b p-5">
                <h2 class="text-lg font-semibold">{{ pilih.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</h2>
                <div class="flex items-center gap-2">
                    <button type="button" class="text-sm font-semibold underline underline-offset-4" @click="pilih = new Date()">Hari ini</button>
                    <button type="button" class="rounded-full bg-muted p-2" aria-label="Minggu sebelumnya" @click="geser(-7)"><ChevronLeft class="size-4" /></button>
                    <button type="button" class="rounded-full bg-muted p-2" aria-label="Minggu berikutnya" @click="geser(7)"><ChevronRight class="size-4" /></button>
                </div>
            </header>
            <div class="overflow-x-auto">
                <div class="grid h-auto min-w-[56rem] auto-rows-max grid-cols-7 items-stretch">
                    <div v-for="h in minggu" :key="h.key" class="flex h-auto min-h-96 min-w-0 flex-col border-r last:border-r-0">
                        <button type="button" class="border-b py-3 text-center" :class="h.aktif ? 'text-primary' : 'text-muted-foreground'" @click="pilih = new Date(`${h.key}T00:00:00`)">
                            <strong class="block text-2xl">{{ h.angka }}</strong><span class="text-sm">{{ h.nama }}</span>
                        </button>
                        <div class="space-y-2 p-2 pb-4">
                            <p v-if="h.tempo" class="rounded-2xl border border-red-600 p-3 text-sm font-semibold text-red-600">Jatuh tempo tagihan</p>
                            <Link v-for="e in h.acara" :key="e.id" :href="`/calendar/${e.id}`" class="block min-w-0 rounded-2xl p-3" :class="warna(e.id)">
                                <p class="truncate text-sm font-semibold">{{ e.title }}</p>
                                <p class="truncate text-xs opacity-85">{{ e.time || 'Sepanjang hari' }}</p>
                                <p v-if="e.note" class="mt-1 truncate text-xs opacity-85">{{ e.note }}</p>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
</template>
