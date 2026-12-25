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
const maxCount = computed(() =>
    Math.max(
        1,
        ...rows.value.flatMap((row) => [
            row.views,
            row.clicks,
            row.submissions,
        ]),
    ),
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

function barWidth(value: number) {
    return `${Math.max(0, (value / maxCount.value) * 100)}%`;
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

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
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
                </div>
                <div
                    class="flex gap-2"
                    role="group"
                    aria-label="Periode grafik promosi"
                >
                    <button
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-sm"
                        :aria-pressed="period === 'daily'"
                        @click="period = 'daily'"
                    >
                        Harian
                    </button>
                    <button
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-sm"
                        :aria-pressed="period === 'monthly'"
                        @click="period = 'monthly'"
                    >
                        Bulanan
                    </button>
                </div>
            </div>

            <div v-if="rows.length" class="space-y-3">
                <div
                    v-for="row in rows"
                    :key="row.date"
                    class="grid grid-cols-[4.5rem_1fr_auto] items-center gap-3 text-xs"
                >
                    <span class="text-muted-foreground">{{
                        dateLabel(row.date)
                    }}</span>
                    <div class="space-y-1.5">
                        <div class="h-2 overflow-hidden rounded-full bg-muted">
                            <span
                                class="block h-full rounded-full bg-primary"
                                :style="{ width: barWidth(row.views) }"
                            />
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-muted">
                            <span
                                class="block h-full rounded-full bg-foreground"
                                :style="{ width: barWidth(row.clicks) }"
                            />
                        </div>
                    </div>
                    <span class="min-w-24 text-right text-muted-foreground">
                        {{ number(row.views) }} tayangan ·
                        {{ number(row.clicks) }} klik
                    </span>
                </div>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                Data grafik belum tersedia.
            </p>
        </section>
    </section>
</template>
