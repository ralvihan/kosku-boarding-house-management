<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PromotionAnalytics from '@/components/PromotionAnalytics.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sessionApi as api } from '@/services/sessionApi';

type Promotion = {
    id: number;
    kos_id: number;
    kos_name: string;
    owner_name: string;
    owner_email: string;
    amount: number;
    duration_days: number;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    has_proof: boolean;
    created_at: string;
    decided_at: string | null;
    expires_at: string | null;
    views: number;
    clicks: number;
    today_views: number;
    today_clicks: number;
};

const props = defineProps<{
    promotions: Promotion[];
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
    settings: {
        price: number;
        duration_days: number;
        payment_instructions: string;
    };
}>();

const instructions = ref(props.settings.payment_instructions);
const search = ref('');
const noteById = ref<Record<number, string>>({});
const selected = ref<Promotion | null>(null);
const savingSettings = ref(false);
const deciding = ref<number | null>(null);
const error = ref('');
const message = ref('');

watch(
    () => props.settings.payment_instructions,
    (value) => {
        instructions.value = value;
    },
);

const pending = computed(() =>
    props.promotions.filter(
        (promotion) =>
            promotion.status === 'pending' && matchesSearch(promotion),
    ),
);
const history = computed(() =>
    props.promotions.filter((promotion) => matchesSearch(promotion)),
);

function matchesSearch(promotion: Promotion) {
    const query = search.value.trim().toLowerCase();
    return (
        !query ||
        `${promotion.kos_name} ${promotion.owner_name} ${promotion.owner_email} ${promotion.status}`
            .toLowerCase()
            .includes(query)
    );
}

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

async function saveSettings() {
    error.value = '';
    message.value = '';
    savingSettings.value = true;
    try {
        await api.put('/admin/promotion-settings', {
            payment_instructions: instructions.value,
        });
        message.value = 'Instruksi pembayaran berhasil disimpan.';
        router.reload({ only: ['settings'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Instruksi pembayaran gagal disimpan.';
    } finally {
        savingSettings.value = false;
    }
}

async function decide(promotion: Promotion, approve: boolean) {
    error.value = '';
    message.value = '';
    deciding.value = promotion.id;
    try {
        await api.post(`/admin/promotions/${promotion.id}/decide`, {
            approve,
            note: noteById.value[promotion.id] ?? '',
        });
        message.value = approve
            ? `${promotion.kos_name} disetujui dan akan tampil di Pilihan KosKu selama ${promotion.duration_days} hari.`
            : `Pengajuan promosi ${promotion.kos_name} ditolak.`;
        await router.reload({ only: ['promotions', 'metrics'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan promosi gagal diputuskan.';
    } finally {
        deciding.value = null;
    }
}
</script>

<template>
    <Head title="Promosi platform" />

    <main class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link href="/admin/kos-requests" class="text-sm underline">
                    Pengajuan kos
                </Link>
                <Link href="/admin/kos" class="ml-4 text-sm underline">
                    Semua kos
                </Link>
                <h1 class="mt-2 text-2xl font-semibold">Promosi platform</h1>
                <p class="text-sm text-muted-foreground">
                    Verifikasi bukti pembayaran dan atur instruksi transfer.
                </p>
            </div>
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

        <PromotionAnalytics
            :metrics="metrics"
            scope="Keseluruhan KosKu"
            show-kos-count
        />

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div>
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    Pembayaran manual
                </p>
                <h2 class="mt-1 text-lg font-semibold">
                    Instruksi transfer promosi
                </h2>
                <p class="text-sm text-muted-foreground">
                    Tarif tetap {{ rupiah(settings.price) }} untuk
                    {{ settings.duration_days }} hari.
                </p>
            </div>
            <form class="space-y-3" @submit.prevent="saveSettings">
                <div class="grid gap-2">
                    <Label for="payment-instructions"
                        >Instruksi pembayaran</Label
                    >
                    <textarea
                        id="payment-instructions"
                        v-model="instructions"
                        required
                        maxlength="2000"
                        rows="4"
                        class="w-full rounded-md border p-3 text-sm"
                    />
                </div>
                <Button type="submit" :disabled="savingSettings">
                    {{ savingSettings ? 'Menyimpan...' : 'Simpan instruksi' }}
                </Button>
            </form>
        </section>

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Input
                    v-model="search"
                    type="search"
                    class="max-w-md"
                    placeholder="Cari nama kos, pemilik, atau email..."
                />
                <span class="rounded-full border px-3 py-1 text-sm">
                    {{ pending.length }} menunggu ditinjau
                </span>
            </div>

            <div v-if="pending.length" class="space-y-4">
                <article
                    v-for="promotion in pending"
                    :key="promotion.id"
                    class="space-y-4 rounded-xl border p-4"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <span
                                class="rounded-full bg-muted px-2.5 py-1 text-xs"
                            >
                                Menunggu verifikasi
                            </span>
                            <h2 class="mt-2 text-lg font-semibold">
                                {{ promotion.kos_name }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                Diajukan {{ promotion.owner_name }} ·
                                <a
                                    :href="`mailto:${promotion.owner_email}`"
                                    class="underline"
                                >
                                    {{ promotion.owner_email }}
                                </a>
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ rupiah(promotion.amount) }} ·
                                {{ promotion.duration_days }} hari ·
                                {{ dateLabel(promotion.created_at) }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <a
                                v-if="promotion.has_proof"
                                :href="`/api/admin/promotions/${promotion.id}/proof`"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex min-h-9 items-center rounded-md border px-3 text-sm font-medium hover:bg-muted"
                            >
                                Lihat bukti
                            </a>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="selected = promotion"
                            >
                                Detail
                            </Button>
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label :for="`note-${promotion.id}`"
                            >Catatan untuk pemilik</Label
                        >
                        <textarea
                            :id="`note-${promotion.id}`"
                            v-model="noteById[promotion.id]"
                            maxlength="500"
                            rows="2"
                            class="w-full rounded-md border p-3 text-sm"
                            placeholder="Opsional — alasan penolakan atau catatan verifikasi"
                        />
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <Button
                            variant="destructive"
                            :disabled="deciding === promotion.id"
                            @click="decide(promotion, false)"
                        >
                            Tolak bukti
                        </Button>
                        <Button
                            :disabled="deciding === promotion.id"
                            @click="decide(promotion, true)"
                        >
                            Setujui & aktifkan
                            {{ promotion.duration_days }} hari
                        </Button>
                    </div>
                </article>
            </div>
            <p
                v-else
                class="rounded-lg border p-6 text-center text-sm text-muted-foreground"
            >
                Tidak ada promosi yang menunggu verifikasi.
            </p>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div>
                <h2 class="text-lg font-semibold">Riwayat promosi</h2>
                <p class="text-sm text-muted-foreground">
                    Semua pengajuan, termasuk yang menunggu, diterima, dan
                    ditolak.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Kos / pengaju</th>
                            <th class="p-2">Diajukan</th>
                            <th class="p-2">Biaya</th>
                            <th class="p-2">Durasi</th>
                            <th class="p-2">Status</th>
                            <th class="p-2">Tayangan</th>
                            <th class="p-2">Klik</th>
                            <th class="p-2">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="promotion in history"
                            :key="promotion.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-2">
                                <strong>{{ promotion.kos_name }}</strong>
                                <p class="text-xs text-muted-foreground">
                                    {{ promotion.owner_name }} ·
                                    {{ promotion.owner_email }}
                                </p>
                            </td>
                            <td class="p-2">
                                {{ dateLabel(promotion.created_at) }}
                            </td>
                            <td class="p-2">{{ rupiah(promotion.amount) }}</td>
                            <td class="p-2">
                                {{ promotion.duration_days }} hari
                            </td>
                            <td class="p-2">
                                {{
                                    promotion.status === 'approved'
                                        ? 'Diterima'
                                        : promotion.status === 'rejected'
                                          ? 'Ditolak'
                                          : 'Menunggu'
                                }}
                            </td>
                            <td class="p-2">
                                {{
                                    promotion.status === 'approved'
                                        ? promotion.views
                                        : 0
                                }}
                            </td>
                            <td class="p-2">
                                {{
                                    promotion.status === 'approved'
                                        ? promotion.clicks
                                        : 0
                                }}
                            </td>
                            <td class="p-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="selected = promotion"
                                >
                                    Detail
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!history.length">
                            <td
                                colspan="8"
                                class="p-4 text-center text-muted-foreground"
                            >
                                Belum ada riwayat promosi.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="selected"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Detail promosi
                    </p>
                    <h2 class="text-lg font-semibold">
                        {{ selected.kos_name }}
                    </h2>
                </div>
                <Button variant="outline" size="sm" @click="selected = null"
                    >Tutup</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{ selected.owner_name }} · {{ dateLabel(selected.created_at) }}
                <span v-if="selected.decided_at">
                    · Diputuskan {{ dateLabel(selected.decided_at) }}</span
                >
                <span v-if="selected.note">
                    · Catatan: {{ selected.note }}</span
                >
            </p>
            <div class="grid gap-3 sm:grid-cols-3">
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
    </main>
</template>
