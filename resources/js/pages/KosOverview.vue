<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Monthly = { period: string; expected: number; collected: number };
type Summary = {
    rooms_total: number;
    rooms_occupied: number;
    expected_this_month: number;
    collected_this_month: number;
    overdue_count: number;
    pending_payments: number;
    pending_invoices: number;
    pending_adjustments: number;
    pending_requests: number;
    expiring_soon: number;
    monthly: Monthly[];
};
type Kos = {
    id: number;
    name: string;
    latitude: number | null;
    longitude: number | null;
};

const props = defineProps<{ kos: Kos; role: string; summary: Summary }>();
const error = ref('');
const message = ref('');
const generating = ref(false);
const month = new Date().toISOString().slice(0, 7);
const chartMax = computed(() =>
    Math.max(
        1,
        ...props.summary.monthly.flatMap((item) => [
            item.expected,
            item.collected,
        ]),
    ),
);
const occupancy = computed(() =>
    props.summary.rooms_total
        ? Math.round(
              (props.summary.rooms_occupied / props.summary.rooms_total) * 100,
          )
        : 0,
);

function rupiah(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function barHeight(value: number) {
    return `${value ? Math.max(5, Math.round((value / chartMax.value) * 100)) : 0}%`;
}

async function generateInvoices() {
    error.value = '';
    message.value = '';
    generating.value = true;
    try {
        const result = await api.post(
            `/kos/${props.kos.id}/invoices/generate`,
            {
                period: month,
            },
        );
        message.value = result.created
            ? `${result.created} tagihan baru berhasil dibuat.`
            : 'Semua tagihan bulan ini sudah ada.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Tagihan gagal dibuat.';
    } finally {
        generating.value = false;
    }
}
</script>

<template>
    <Head :title="`Ringkasan ${kos.name}`" />

    <main class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link href="/dashboard" class="text-sm underline"
                    >Dashboard</Link
                >
                <h1 class="mt-2 text-2xl font-semibold">{{ kos.name }}</h1>
                <p class="text-sm text-muted-foreground">
                    Ringkasan operasional kos
                </p>
            </div>
            <nav class="flex flex-wrap gap-3 text-sm">
                <Link :href="`/kos/${kos.id}/rooms`" class="underline"
                    >Kamar</Link
                >
                <Link :href="`/kos/${kos.id}/tenancies`" class="underline"
                    >Penghuni</Link
                >
                <Link :href="`/kos/${kos.id}/billing`" class="underline"
                    >Tagihan</Link
                >
                <Link :href="`/kos/${kos.id}/approvals`" class="underline"
                    >Persetujuan</Link
                >
                <Link :href="`/kos/${kos.id}/chat`" class="underline"
                    >Obrolan</Link
                >
                <Link :href="`/kos/${kos.id}/settings`" class="underline"
                    >Pengaturan</Link
                >
                <Link
                    v-if="role === 'owner'"
                    :href="`/kos/${kos.id}/promotion`"
                    class="underline"
                    >Promosi</Link
                >
            </nav>
        </header>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <p
            v-if="message"
            role="status"
            class="rounded-lg border border-primary/30 bg-primary/10 p-3 text-sm"
        >
            {{ message }}
        </p>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Kamar terisi</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ summary.rooms_occupied }} / {{ summary.rooms_total }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ occupancy }}% terisi
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Tagihan bulan ini</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ rupiah(summary.expected_this_month) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Terkumpul bulan ini</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ rupiah(summary.collected_this_month) }}
                </p>
            </article>
            <article class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Tagihan terlambat</p>
                <p
                    class="mt-1 text-2xl font-semibold"
                    :class="summary.overdue_count ? 'text-destructive' : ''"
                >
                    {{ summary.overdue_count }}
                </p>
            </article>
        </section>

        <section class="rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Arus kas enam bulan</h2>
            <div class="mt-4 grid h-56 grid-cols-6 items-end gap-3">
                <div
                    v-for="item in summary.monthly"
                    :key="item.period"
                    class="flex h-full flex-col items-center justify-end gap-2"
                >
                    <div
                        class="flex h-40 w-full items-end justify-center gap-1"
                    >
                        <div
                            class="w-5 rounded-t bg-primary/40"
                            :style="{ height: barHeight(item.expected) }"
                            :title="`Tagihan: ${rupiah(item.expected)}`"
                        />
                        <div
                            class="w-5 rounded-t bg-primary"
                            :style="{ height: barHeight(item.collected) }"
                            :title="`Terkumpul: ${rupiah(item.collected)}`"
                        />
                    </div>
                    <span class="text-xs text-muted-foreground">{{
                        item.period.slice(5)
                    }}</span>
                </div>
            </div>
            <p class="mt-2 text-xs text-muted-foreground">
                Batang terang: tagihan · batang gelap: pembayaran terkonfirmasi
            </p>
        </section>

        <section class="rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Perlu tindakan</h2>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                <Link
                    :href="`/kos/${kos.id}/billing`"
                    class="rounded-lg border p-3 text-sm"
                >
                    Pembayaran menunggu konfirmasi:
                    <strong>{{ summary.pending_payments }}</strong>
                </Link>
                <Link
                    :href="`/kos/${kos.id}/billing`"
                    class="rounded-lg border p-3 text-sm"
                >
                    Tagihan perlu ditindaklanjuti:
                    <strong>{{ summary.pending_invoices }}</strong>
                </Link>
                <Link
                    :href="`/kos/${kos.id}/approvals`"
                    class="rounded-lg border p-3 text-sm"
                >
                    Pengajuan sewa:
                    <strong>{{ summary.pending_requests }}</strong>
                </Link>
                <Link
                    :href="`/kos/${kos.id}/approvals`"
                    class="rounded-lg border p-3 text-sm"
                >
                    Keringanan tagihan:
                    <strong>{{ summary.pending_adjustments }}</strong>
                </Link>
                <Link
                    :href="`/kos/${kos.id}/tenancies`"
                    class="rounded-lg border p-3 text-sm"
                >
                    Sewa berakhir dalam 30 hari:
                    <strong>{{ summary.expiring_soon }}</strong>
                </Link>
            </div>
        </section>

        <section class="rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Tagihan bulanan</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Aman dijalankan berulang kali; tagihan yang sudah ada tidak
                digandakan.
            </p>
            <button
                type="button"
                :disabled="generating"
                class="mt-3 min-h-10 rounded-full border px-5 text-sm disabled:opacity-50"
                @click="generateInvoices"
            >
                {{
                    generating
                        ? 'Memproses…'
                        : 'Pastikan tagihan bulan ini lengkap'
                }}
            </button>
        </section>
    </main>
</template>
