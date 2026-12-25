<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type TenancyRequest = {
    id: number;
    tenancy_id: number;
    type: 'renew' | 'checkout';
    requested_months: number | null;
    requested_end_date: string | null;
    proposed_price: number | null;
    status: string;
    note: string | null;
    resident_name: string;
    resident_avatar_url: string | null;
    room_number: string;
    created_at: string;
};

const props = defineProps<{
    kosId: number;
    requests: TenancyRequest[];
    role: string;
}>();
const requests = ref([...props.requests]);
const prices = reactive<Record<number, string>>({});
const overrides = reactive<Record<number, boolean>>({});
const notes = reactive<Record<number, string>>({});
const error = ref('');
const message = ref('');
const busyId = ref<number | null>(null);

async function load() {
    error.value = '';
    try {
        requests.value = await api.get(
            `/kos/${props.kosId}/requests?status=pending`,
        );
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan gagal dimuat.';
    }
}

async function decide(request: TenancyRequest, approve: boolean) {
    error.value = '';
    message.value = '';
    busyId.value = request.id;
    try {
        const proposedPrice = prices[request.id];
        await api.post(`/kos/${props.kosId}/requests/${request.id}/decide`, {
            approve,
            note: notes[request.id] ?? '',
            proposed_price:
                approve && proposedPrice ? Number(proposedPrice) : null,
            override: approve && Boolean(overrides[request.id]),
        });
        message.value = approve ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Keputusan pengajuan gagal disimpan.';
    } finally {
        busyId.value = null;
    }
}

function dateLabel(date: string | null) {
    if (!date) return '—';
    return new Date(`${date}T00:00:00`).toLocaleDateString('id-ID');
}
</script>

<template>
    <Head title="Persetujuan penghuni" />

    <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <Link href="/dashboard" class="text-sm underline">
                    Dashboard
                </Link>
                <h1 class="mt-2 text-2xl font-semibold">
                    Persetujuan penghuni
                </h1>
            </div>
            <Link :href="`/kos/${kosId}/tenancies`" class="text-sm underline">
                Kelola penghuni
            </Link>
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

        <section class="space-y-3">
            <article
                v-for="request in requests"
                :key="request.id"
                class="space-y-4 rounded-xl border bg-card p-5"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">
                            Kamar {{ request.room_number }} ·
                            {{ request.resident_name }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{
                                request.type === 'renew'
                                    ? `Minta perpanjangan ${request.requested_months} bulan`
                                    : `Minta keluar tanggal ${dateLabel(request.requested_end_date)}`
                            }}
                        </p>
                    </div>
                    <span class="rounded-full bg-muted px-3 py-1 text-xs">
                        Menunggu
                    </span>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        v-if="request.type === 'renew'"
                        class="grid gap-1 text-sm"
                    >
                        Harga baru (kosongkan untuk tetap)
                        <input
                            v-model="prices[request.id]"
                            type="number"
                            min="1"
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                    <label class="grid gap-1 text-sm sm:col-span-2">
                        Catatan keputusan (opsional)
                        <input
                            v-model="notes[request.id]"
                            maxlength="255"
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                    <label
                        v-if="request.type === 'renew'"
                        class="flex items-center gap-2 text-sm sm:col-span-2"
                    >
                        <input
                            v-model="overrides[request.id]"
                            type="checkbox"
                        />
                        Setujui meski ada tagihan terlambat
                    </label>
                </div>

                <p
                    v-if="request.type === 'checkout'"
                    class="text-sm text-muted-foreground"
                >
                    Persetujuan hanya menetapkan tanggal keluar. Selesaikan sewa
                    di menu Penghuni saat penghuni benar-benar keluar.
                </p>

                <div class="flex gap-2">
                    <button
                        type="button"
                        :disabled="busyId !== null"
                        class="min-h-9 rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50"
                        @click="decide(request, true)"
                    >
                        {{ busyId === request.id ? 'Menyimpan…' : 'Setujui' }}
                    </button>
                    <button
                        type="button"
                        :disabled="busyId !== null"
                        class="min-h-9 rounded-full border border-destructive/50 px-4 text-sm text-destructive disabled:opacity-50"
                        @click="decide(request, false)"
                    >
                        Tolak
                    </button>
                </div>
            </article>
            <p
                v-if="requests.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                Tidak ada pengajuan yang menunggu keputusan.
            </p>
        </section>
    </main>
</template>
