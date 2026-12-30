<script setup lang="ts">
import Flash from '@/components/kosku/Flash.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import KosFields from '@/components/kosku/KosFields.vue';
import { kosPayload } from '@/lib/kosForm';
import type { KosFormData } from '@/lib/kosForm';
import { sessionApi as api } from '@/services/sessionApi';

type Kos = {
    id: number;
    name: string;
    description: string | null;
    address: string;
    city: string;
    district: string | null;
    village: string | null;
    postal_code: string | null;
    rental_periods: string[];
    gender_type: string;
    rules: string | null;
    facilities: string[];
    contact_phone: string | null;
    latitude: number | null;
    longitude: number | null;
    status: string;
    deactivation_requested_at: string | null;
    deactivation_reason: string | null;
};

const props = defineProps<{ kos: Kos; role: string }>();
const form = ref<KosFormData>({
    name: props.kos.name,
    description: props.kos.description ?? '',
    address: props.kos.address,
    village: props.kos.village ?? '',
    city: props.kos.city,
    district: props.kos.district ?? '',
    postal_code: props.kos.postal_code ?? '',
    gender_type: props.kos.gender_type,
    rental_periods: [...props.kos.rental_periods],
    rules: (props.kos.rules ?? '').split('\n').filter(Boolean),
    facilities: [...props.kos.facilities],
    contact_phone: props.kos.contact_phone ?? '',
    latitude: props.kos.latitude === null ? '' : String(props.kos.latitude),
    longitude: props.kos.longitude === null ? '' : String(props.kos.longitude),
});
const saving = ref(false);
const error = ref('');
const message = ref('');

const reason = ref('');
const sending = ref(false);

async function deactivation(cancel: boolean) {
    sending.value = true;
    error.value = '';
    try {
        if (cancel) await api.delete(`/kos/${props.kos.id}/deactivation`);
        else await api.post(`/kos/${props.kos.id}/deactivation`, { reason: reason.value.trim() });
        reason.value = '';
        router.reload();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Pengajuan gagal dikirim.';
    } finally {
        sending.value = false;
    }
}

async function save() {
    error.value = '';
    message.value = '';
    if ((form.value.latitude === '') !== (form.value.longitude === '')) {
        error.value =
            'Latitude dan longitude harus diisi keduanya atau dikosongkan keduanya.';
        return;
    }

    if (!form.value.rental_periods.length) {
        error.value = 'Silakan pilih minimal satu periode sewa.';
        return;
    }

    saving.value = true;
    try {
        await api.put(`/kos/${props.kos.id}`, kosPayload(form.value));
        message.value = 'Data kos berhasil disimpan.';
        router.reload({ only: ['kos'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Perubahan data kos tidak dapat disimpan. Silakan coba kembali.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Head :title="`Pengaturan ${kos.name}`" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <form
            class="grid gap-4 rounded-xl border bg-card p-5"
            @submit.prevent="save"
        >
            <KosFields v-model="form" />

            <button
                type="submit"
                :disabled="saving"
                class="min-h-10 w-fit justify-self-end rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
            >
                {{ saving ? 'Menyimpan…' : 'Simpan perubahan' }}
            </button>
        </form>

        <section v-if="['verified', 'suspended'].includes(kos.status)" class="space-y-3 rounded-xl border border-destructive bg-card p-5">
            <h2 class="font-semibold">Nonaktifkan kos</h2>
            <template v-if="kos.deactivation_requested_at">
                <p class="text-sm">Menunggu verifikasi admin.</p>
                <p class="text-sm break-words text-muted-foreground">Alasan: {{ kos.deactivation_reason }}</p>
                <button type="button" :disabled="sending" class="rounded-full bg-destructive px-4 py-2 text-sm font-medium text-white disabled:opacity-50" @click="deactivation(true)">Batalkan pengajuan</button>
            </template>
            <template v-else>
                <p class="text-sm text-muted-foreground">Setelah disetujui admin, kos ini hilang dari akun pemilik dan pengelola serta dari pencarian.</p>
                <textarea v-model="reason" maxlength="255" rows="3" aria-label="Alasan penonaktifan" class="w-full rounded-xl border-2! border-input! bg-card! p-3 text-sm" placeholder="Alasan, misalnya kos dijual"></textarea>
                <div class="flex justify-end">
                    <button type="button" :disabled="sending || !reason.trim()" class="rounded-full bg-destructive px-4 py-2 text-sm text-white disabled:opacity-50" @click="deactivation(false)">Ajukan nonaktif</button>
                </div>
            </template>
        </section>
    </main>
</template>

