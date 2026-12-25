<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type KosRequest = {
    id: number;
    kos_id: number;
    kos_name: string;
    city: string;
    address: string;
    description: string | null;
    gender_type: string;
    contact_phone: string | null;
    latitude: number | null;
    longitude: number | null;
    applicant: string;
    email: string;
    created_at: string;
};

const props = defineProps<{ requests: KosRequest[] }>();
const requests = ref([...props.requests]);
const notes = ref<Record<number, string>>({});
const error = ref('');
const message = ref('');
const processingId = ref<number | null>(null);

async function decide(request: KosRequest, approve: boolean) {
    error.value = '';
    message.value = '';
    processingId.value = request.id;

    try {
        await api.post(`/admin/kos-requests/${request.id}/decide`, {
            approve,
            note: notes.value[request.id] ?? '',
        });
        requests.value = requests.value.filter(
            (item) => item.id !== request.id,
        );
        message.value = approve
            ? `${request.kos_name} disetujui. Pemohon sekarang menjadi pemilik kos.`
            : `${request.kos_name} ditolak.`;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan kos gagal diputuskan.';
    } finally {
        processingId.value = null;
    }
}
</script>

<template>
    <Head title="Tinjau pengajuan kos" />

    <main class="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-8">
        <header>
            <div class="flex flex-wrap gap-4">
                <Link href="/dashboard" class="text-sm underline">
                    Kembali ke dashboard
                </Link>
                <Link href="/admin/promotions" class="text-sm underline">
                    Promosi platform
                </Link>
                <Link href="/admin/kos" class="text-sm underline">
                    Semua kos
                </Link>
            </div>
            <h1 class="mt-3 text-2xl font-semibold">Tinjau pengajuan kos</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Periksa data dan pemohon sebelum menyetujui penayangan kos.
            </p>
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

        <p
            v-if="requests.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Tidak ada pengajuan yang menunggu verifikasi.
        </p>

        <article
            v-for="request in requests"
            :key="request.id"
            class="space-y-4 rounded-xl border bg-card p-5"
        >
            <div>
                <span class="rounded-full bg-muted px-3 py-1 text-xs">
                    Menunggu verifikasi
                </span>
                <h2 class="mt-3 text-lg font-semibold">
                    {{ request.kos_name }}
                </h2>
                <p class="text-sm">{{ request.address }}, {{ request.city }}</p>
                <p
                    v-if="request.description"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    {{ request.description }}
                </p>
                <p class="mt-2 text-sm text-muted-foreground">
                    Jenis {{ request.gender_type }}
                    <span v-if="request.contact_phone">
                        · {{ request.contact_phone }}
                    </span>
                    <span
                        v-if="
                            request.latitude !== null &&
                            request.longitude !== null
                        "
                    >
                        · Koordinat {{ request.latitude }},
                        {{ request.longitude }}
                    </span>
                </p>
                <p class="mt-2 text-sm">
                    Pemohon: {{ request.applicant }} ·
                    <a :href="`mailto:${request.email}`" class="underline">
                        {{ request.email }}
                    </a>
                </p>
            </div>

            <label class="grid gap-1 text-sm font-medium">
                Catatan untuk pemohon
                <textarea
                    v-model="notes[request.id]"
                    maxlength="255"
                    rows="2"
                    class="rounded-md border p-3"
                    placeholder="Opsional — alasan penolakan atau catatan verifikasi"
                />
            </label>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :disabled="processingId !== null"
                    class="min-h-10 rounded-full border border-destructive px-5 text-sm font-medium text-destructive disabled:opacity-50"
                    @click="decide(request, false)"
                >
                    Tolak pengajuan
                </button>
                <button
                    type="button"
                    :disabled="processingId !== null"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    @click="decide(request, true)"
                >
                    Setujui & jadikan pemilik
                </button>
            </div>
        </article>
    </main>
</template>
