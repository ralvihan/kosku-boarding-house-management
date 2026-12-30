<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ tanda?: string[]; acara?: string[] }>(); // merah: jatuh tempo, biru: acara
const bulan = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
const geser = (n: number) => (bulan.value = new Date(bulan.value.getFullYear(), bulan.value.getMonth() + n, 1));
const sel = computed(() => {
    const awal = 1 - bulan.value.getDay();
    return Array.from({ length: 42 }, (_, i) => {
        const d = new Date(bulan.value.getFullYear(), bulan.value.getMonth(), awal + i);
        const key = d.toLocaleDateString('sv-SE');
        return { key, hari: d.getDate(), luar: d.getMonth() !== bulan.value.getMonth(), kini: key === new Date().toLocaleDateString('sv-SE'), ada: props.tanda?.some((t) => t.slice(0, 10) === key), biru: (props.acara ?? (usePage().props.acaraSaya as string[] | undefined))?.some((t) => t.slice(0, 10) === key) };
    });
});
</script>

<template>
    <article class="rounded-3xl border bg-card p-4">
        <div class="flex items-center justify-between">
            <button type="button" class="rounded-xl bg-muted p-2" aria-label="Bulan sebelumnya" @click="geser(-1)"><ChevronLeft class="size-4" /></button>
            <strong>{{ bulan.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) }}</strong>
            <button type="button" class="rounded-xl bg-muted p-2" aria-label="Bulan berikutnya" @click="geser(1)"><ChevronRight class="size-4" /></button>
        </div>
        <div class="mt-3 grid grid-cols-7 gap-y-1 text-center text-sm">
            <span v-for="(h, i) in ['M', 'S', 'S', 'R', 'K', 'J', 'S']" :key="i" class="py-1 font-semibold">{{ h }}</span>
            <Link v-for="c in sel" :href="`/calendar?date=${c.key}`" :aria-label="`Buka ${c.key}`" :key="c.key" class="hover:bg-muted relative mx-auto flex size-8 items-center justify-center rounded-full" :class="{ 'bg-primary font-semibold text-primary-foreground': c.kini, 'text-muted-foreground opacity-60': c.luar }">
                {{ c.hari }}<i v-if="c.ada" class="absolute top-0 size-1.5 rounded-full bg-red-600" title="Jatuh tempo tagihan" /><i v-if="c.biru" class="absolute bottom-0 size-1.5 rounded-full bg-blue-600" title="Acara" />
            </Link>
        </div>
    </article>
</template>
