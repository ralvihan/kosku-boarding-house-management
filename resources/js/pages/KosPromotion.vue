<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PromotionAnalytics from '@/components/PromotionAnalytics.vue';
import { Button } from '@/components/ui/button';
import { sessionApi as api } from '@/services/sessionApi';

type Promotion = {
    id: number;
    kos_id: number;
    amount: number;
    duration_days: number;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    has_proof: boolean;
    created_at: string;
    decided_at: string | null;
    expires_at: string | null;
    is_active: boolean;
    views: number;
    clicks: number;
    today_views: number;
    today_clicks: number;
};

type Overview = {
    settings: {
        price: number;
        duration_days: number;
        payment_instructions: string;
    };
    promotion: Promotion | null;
    history: Promotion[];
    metrics: {
        kos_count: number;
        total: number;
        pending: number;
        approved: number;
        rejected: number;
        active: number;
        views: number;
        clicks: number;
        daily: {
            date: string;
            submissions: number;
            views: number;
            clicks: number;
        }[];
        monthly: {
            date: string;
            submissions: number;
            views: number;
            clicks: number;
        }[];
    };
};

const props = defineProps<{ kosId: number; overview: Overview }>();
const overview = ref(props.overview);
const proof = ref<File | null>(null);
const proofInputKey = ref(0);
const selected = ref<Promotion | null>(null);
const error = ref('');
const message = ref('');
const submitting = ref(false);

watch(
    () => props.overview,
    (value) => {
        overview.value = value;
    },
);

function rupiah(value: number) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function dateLabel(value: string | null) {
    return value
        ? new Date(value.replace(' ', 'T')).toLocaleString('id-ID')
        : '—';
}

function statusLabel(status: Promotion['status']) {
    return status === 'approved'
        ? 'Diterima'
        : status === 'rejected'
          ? 'Ditolak'
          : 'Menunggu';
}

function chooseProof(event: Event) {
    proof.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

async function submit() {
    error.value = '';
    message.value = '';
    if (!proof.value) {
        error.value = 'Pilih bukti transfer terlebih dahulu.';
        return;
    }

    const form = new FormData();
    form.append('proof', proof.value);
    submitting.value = true;
    try {
        await api.upload(`/kos/${props.kosId}/promotion`, form);
        overview.value = await api.get(`/kos/${props.kosId}/promotion`);
        proof.value = null;
        proofInputKey.value++;
        message.value =
            'Bukti pembayaran terkirim. Tunggu verifikasi admin platform.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan promosi gagal dikirim.';
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Head title="Promosi kos" />

    <main class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-8">
        <header>
            <Link :href="`/kos/${kosId}/dashboard`" class="text-sm underline">
                Kembali ke dashboard kos
            </Link>
            <h1 class="mt-2 text-2xl font-semibold">Promosi · Pilihan KosKu</h1>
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

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div>
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    Pilihan KosKu
                </p>
                <h2 class="mt-1 text-lg font-semibold">Ajukan promosi</h2>
                <p class="text-sm text-muted-foreground">
                    Biaya {{ rupiah(overview.settings.price) }} untuk
                    {{ overview.settings.duration_days }} hari.
                </p>
            </div>

            <p
                v-if="overview.promotion?.is_active"
                class="rounded-lg bg-primary/10 p-3 text-sm"
            >
                Promosi aktif sampai
                {{ dateLabel(overview.promotion.expires_at) }}.
            </p>
            <p
                v-else-if="overview.promotion?.status === 'pending'"
                class="rounded-lg bg-muted p-3 text-sm"
            >
                Menunggu verifikasi sejak
                {{ dateLabel(overview.promotion.created_at) }}.
            </p>

            <template v-else>
                <p
                    v-if="overview.promotion?.status === 'rejected'"
                    class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm"
                >
                    Pengajuan ditolak{{
                        overview.promotion.note
                            ? `: ${overview.promotion.note}`
                            : '.'
                    }}
                </p>
                <div
                    v-if="overview.settings.payment_instructions"
                    class="space-y-3 rounded-lg bg-muted p-4"
                >
                    <div>
                        <h3 class="font-medium">Instruksi pembayaran</h3>
                        <p class="mt-1 text-sm whitespace-pre-line">
                            {{ overview.settings.payment_instructions }}
                        </p>
                    </div>
                    <form class="space-y-3" @submit.prevent="submit">
                        <label class="grid gap-2 text-sm font-medium">
                            Bukti transfer
                            <input
                                :key="proofInputKey"
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                required
                                @change="chooseProof"
                            />
                            <span class="font-normal text-muted-foreground">
                                JPG, PNG, WEBP, atau PDF; maksimal 5 MB.
                            </span>
                        </label>
                        <Button type="submit" :disabled="submitting">
                            {{ submitting ? 'Mengirim...' : 'Ajukan promosi' }}
                        </Button>
                    </form>
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    Instruksi pembayaran belum tersedia. Hubungi admin platform.
                </p>
            </template>
        </section>

        <PromotionAnalytics
            :metrics="overview.metrics"
            :scope="`Statistik · Kos #${kosId}`"
        />

        <section
            v-if="selected"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Detail promosi</h2>
                <Button variant="outline" size="sm" @click="selected = null">
                    Tutup
                </Button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border p-3">
                    <p class="text-sm text-muted-foreground">Tayangan</p>
                    <p class="text-xl font-semibold">
                        {{
                            selected.status === 'approved' ? selected.views : 0
                        }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Hari ini
                        {{
                            selected.status === 'approved'
                                ? selected.today_views
                                : 0
                        }}
                    </p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-sm text-muted-foreground">Klik</p>
                    <p class="text-xl font-semibold">
                        {{
                            selected.status === 'approved' ? selected.clicks : 0
                        }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Hari ini
                        {{
                            selected.status === 'approved'
                                ? selected.today_clicks
                                : 0
                        }}
                    </p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-sm text-muted-foreground">Status</p>
                    <p class="text-xl font-semibold">
                        {{ statusLabel(selected.status) }}
                    </p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-sm text-muted-foreground">Berakhir</p>
                    <p class="text-sm font-semibold">
                        {{
                            selected.status === 'approved'
                                ? dateLabel(selected.expires_at)
                                : '—'
                        }}
                    </p>
                </div>
            </div>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div>
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    Riwayat pengajuan
                </p>
                <h2 class="mt-1 text-lg font-semibold">Promosi saya</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[620px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Tanggal</th>
                            <th class="p-2">Nominal</th>
                            <th class="p-2">Durasi</th>
                            <th class="p-2">Status</th>
                            <th class="p-2">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in overview.history"
                            :key="item.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-2">
                                {{ dateLabel(item.created_at) }}
                            </td>
                            <td class="p-2">{{ rupiah(item.amount) }}</td>
                            <td class="p-2">{{ item.duration_days }} hari</td>
                            <td class="p-2">{{ statusLabel(item.status) }}</td>
                            <td class="p-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="selected = item"
                                >
                                    Lihat statistik
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!overview.history.length">
                            <td
                                colspan="5"
                                class="p-4 text-center text-muted-foreground"
                            >
                                Belum ada riwayat pengajuan promosi.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
