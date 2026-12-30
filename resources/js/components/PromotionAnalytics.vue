<script setup lang="ts">
import { computed, ref } from 'vue';

type Point = {
    date: string;
    submissions: number;
    views: number;
    clicks: number;
};

type Metrics = {
    kos_count: number;
    total: number;
    pending: number;
    approved: number;
    rejected: number;
    active: number;
    views: number;
    clicks: number;
    daily: Point[];
    monthly: Point[];
};

const props = withDefaults(
    defineProps<{
        metrics: Metrics;
        scope?: string;
        showKosCount?: boolean;
        tayang?: [string, string][];
    }>(),
    {
        scope: 'Promosi',
        showKosCount: false,
    },
);

const period = ref<'daily' | 'monthly'>('daily');
const rows = computed(() =>
    period.value === 'daily' ? props.metrics.daily : props.metrics.monthly,
);
const hover = ref<number | null>(null);
const tip = ref({ x: 0, y: 0, flip: false });

function track(event: MouseEvent) {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const x = event.clientX - box.left;
    const last = rows.value.length - 1;
    hover.value = Math.min(last, Math.max(0, Math.floor((x / box.width) * rows.value.length)));
    tip.value = { x, y: event.clientY - box.top, flip: x > box.width / 2 };
}
const step = computed(() => {
    const highest = Math.max(1, ...rows.value.flatMap((row) => [row.views, row.clicks]));
    const raw = highest / 4;
    const power = 10 ** Math.floor(Math.log10(raw));
    return Math.max(1, ([1, 2, 5, 10].find((unit) => unit * power >= raw) ?? 10) * power);
});
const top = computed(() => {
    const highest = Math.max(1, ...rows.value.flatMap((row) => [row.views, row.clicks]));
    return Math.ceil(highest / step.value) * step.value;
});
const ticks = computed(() =>
    Array.from({ length: Math.round(top.value / step.value) + 1 }, (_, index) => index * step.value),
);

function number(value: number) {
    return new Intl.NumberFormat('id-ID').format(value || 0);
}

function dateLabel(value: string) {
    const date = new Date(`${value}T00:00:00`);
    return period.value === 'daily'
        ? date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' })
        : date.toLocaleDateString('id-ID', { month: 'short', year: '2-digit' });
}

function fullLabel(value: string) {
    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', { day: period.value === 'daily' ? 'numeric' : undefined, month: 'long', year: 'numeric' });
}

function percent(value: number) {
    return `${Math.max(0, (value / top.value) * 100)}%`;
}
</script>

<template>
    <section class="space-y-4">
        <div>
            <p
                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ scope }}
            </p>
            <h2 class="mt-1 text-lg font-semibold">Ringkasan promosi</h2>
        </div>

        <div class="flex flex-wrap gap-3 *:grow *:basis-full sm:*:basis-[calc(50%-0.75rem)] lg:*:basis-[calc(25%-0.75rem)]">
            <article v-for="[label, nilai] in tayang" :key="label" class="rounded-xl border bg-card p-4 lg:!basis-[calc(50%-0.75rem)]">
                <p class="text-sm text-muted-foreground">{{ label }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ nilai }}</p>
            </article>
            <article v-if="showKosCount" class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Kos yang mengajukan</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.kos_count) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Total pengajuan</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.total) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Menunggu</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.pending) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Diterima</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.approved) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Ditolak</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.rejected) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Promosi aktif</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.active) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Total tayangan</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.views) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Total klik</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ number(metrics.clicks) }}
                </p>
            </article>
        </div>

        <section class="space-y-4 rounded-xl border bg-card p-4 md:p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold">Tayangan dan klik promosi</h3>
                    <p class="text-sm text-muted-foreground">
                        {{
                            period === 'daily'
                                ? '7 hari terakhir'
                                : '12 bulan terakhir'
                        }}
                    </p>
                    <div class="mt-2 flex gap-4 text-sm text-muted-foreground">
                        <span class="flex items-center gap-2"><i class="size-3 rounded-sm bg-primary" />Tayangan</span>
                        <span class="flex items-center gap-2"><i class="size-3 rounded-sm bg-foreground" />Klik</span>
                    </div>
                </div>
                <select v-model="period" data-slot="select" aria-label="Periode grafik promosi" class="h-9 w-32 shrink-0 rounded-full border bg-card pl-3 text-sm" @change="hover = null">
                    <option value="daily">Harian</option>
                    <option value="monthly">Bulanan</option>
                </select>
            </div>

            <template v-if="rows.length">
                <div class="space-y-3">
                    <div class="overflow-x-auto pt-3">
                        <div class="min-w-[32rem]">
                            <div class="flex gap-3">
                                <div class="relative h-64 w-8 shrink-0 text-xs text-muted-foreground">
                                    <span v-for="tick in ticks" :key="tick" class="absolute right-0 translate-y-1/2" :style="{ bottom: percent(tick) }">
                                        {{ number(tick) }}
                                    </span>
                                </div>
                                <div class="relative h-64 flex-1">
                                    <span v-for="tick in ticks" :key="tick" class="absolute inset-x-0 border-t" :style="{ bottom: percent(tick) }" />
                                    <div class="relative flex h-full" @mousemove="track" @mouseleave="hover = null">
                                        <div v-for="(row, index) in rows" :key="row.date" class="flex h-full flex-1 items-end justify-center gap-1 rounded-md px-1" :class="{ 'bg-muted/50': hover === index }">
                                            <span class="w-full max-w-7 rounded-t-md bg-primary transition-[height] duration-300" :style="{ height: percent(row.views) }" />
                                            <span class="w-full max-w-7 rounded-t-md bg-foreground transition-[height] duration-300" :style="{ height: percent(row.clicks) }" />
                                        </div>
                                        <div v-if="hover !== null && rows[hover]" :style="{ left: `${tip.x}px`, top: `${tip.y}px`, transform: `translate(${tip.flip ? 'calc(-100% - 12px)' : '12px'}, -50%)` }" class="pointer-events-none absolute z-10 rounded-lg border bg-card px-3 py-2 text-xs whitespace-nowrap text-muted-foreground shadow-sm">
                                            <strong class="text-foreground">{{ fullLabel(rows[hover].date) }}</strong>
                                            <p>Tayangan: {{ number(rows[hover].views) }}</p>
                                            <p>Klik: {{ number(rows[hover].clicks) }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-2 flex pl-11 text-xs text-muted-foreground">
                                <span v-for="row in rows" :key="row.date" class="flex-1 text-center">{{ dateLabel(row.date) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
            <p v-else class="text-sm text-muted-foreground">
                Data grafik belum tersedia.
            </p>
        </section>
    </section>
</template>

