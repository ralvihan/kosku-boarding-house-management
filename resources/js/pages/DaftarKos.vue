<script setup lang="ts">
import { X } from '@lucide/vue';
import Flash from '@/components/kosku/Flash.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import KosFields from '@/components/kosku/KosFields.vue';
import { kosPayload } from '@/lib/kosForm';
import type { KosFormData } from '@/lib/kosForm';
import { sessionApi as api } from '@/services/sessionApi';

const blank = (): KosFormData => ({
    name: '', description: '', address: '', village: '', district: '', city: '', postal_code: '',
    gender_type: '', rental_periods: [], contact_phone: '', latitude: '', longitude: '', rules: [], facilities: [],
});
const form = ref(blank());
const error = ref('');
const message = ref('');
const submitting = ref(false);
const photos = ref<File[]>([]);
const failedPhotos = ref<Array<{ file: File; message: string }>>([]);
const failedPhotoKosId = ref<number | null>(null);
const photoInput = ref<HTMLInputElement | null>(null);
const maxPhotos = 8;
function pickPhotos(event: Event) {
    const input = event.target as HTMLInputElement;

    for (const file of Array.from(input.files ?? [])) {
        if (photos.value.length >= maxPhotos) {
            error.value = `Jumlah foto maksimal adalah ${maxPhotos}.`;
            break;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            error.value = `${file.name}: format foto harus JPG, PNG, atau WEBP.`;
            continue;
        }
        if (file.size > 5 * 1024 * 1024) {
            error.value = `${file.name}: ukuran foto maksimal 5 MB.`;
            continue;
        }
        photos.value.push(file);
    }

    input.value = '';
}

async function createKos() {
    error.value = '';
    message.value = '';
    if (!form.value.rental_periods.length) {
        error.value = 'Silakan pilih minimal satu periode sewa.';
        return;
    }
    submitting.value = true;

    try {
        const result = await api.post('/kos', kosPayload(form.value));
        form.value = blank();
        const selectedPhotos = photos.value;
        photos.value = [];
        const uploadFailures: Array<{ file: File; message: string }> = [];

        for (const photo of selectedPhotos) {
            try {
                await uploadPhoto(result.id, photo);
            } catch (exception) {
                uploadFailures.push({
                    file: photo,
                    message:
                        exception instanceof Error
                            ? exception.message
                            : 'Gagal diunggah.',
                });
            }
        }

        failedPhotos.value = uploadFailures;
        failedPhotoKosId.value = uploadFailures.length ? result.id : null;
        message.value =
            'Pengajuan berhasil dikirim. Kos akan aktif setelah ditinjau oleh admin.';
        window.scrollTo({ top: 0 });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan kos tidak dapat dikirim. Silakan coba kembali.';
    } finally {
        submitting.value = false;
    }
}

async function uploadPhoto(kosId: number, photo: File) {
    const formData = new FormData();
    formData.append('photo', photo);
    await api.upload(`/me/kos/${kosId}/photos`, formData);
}

async function retryFailedPhotos() {
    if (failedPhotoKosId.value === null || submitting.value) return;

    submitting.value = true;
    const remaining: Array<{ file: File; message: string }> = [];

    for (const failure of failedPhotos.value) {
        try {
            await uploadPhoto(failedPhotoKosId.value, failure.file);
        } catch (exception) {
            remaining.push({
                file: failure.file,
                message:
                    exception instanceof Error
                        ? exception.message
                        : 'Gagal diunggah.',
            });
        }
    }

    failedPhotos.value = remaining;
    if (remaining.length === 0) {
        failedPhotoKosId.value = null;
        message.value = 'Semua foto berhasil diunggah.';
        window.scrollTo({ top: 0 });
    }
    submitting.value = false;
}

</script>

<template>
    <Head title="Daftarkan kos" />

    <section class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />
        <div
            v-if="failedPhotos.length"
            class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm"
            role="alert"
        >
            <p>Beberapa foto belum berhasil diunggah:</p>
            <ul class="mt-1 list-inside list-disc">
                <li v-for="failure in failedPhotos" :key="failure.file.name">
                    {{ failure.file.name }}: {{ failure.message }}
                </li>
            </ul>
            <button
                type="button"
                class="mt-2 underline disabled:opacity-50"
                :disabled="submitting"
                @click="retryFailedPhotos"
            >
                Coba unggah lagi
            </button>
        </div>

        <form class="grid gap-5 rounded-xl border bg-card p-5" @submit.prevent="createKos">
            <KosFields v-model="form" />
                <div class="grid gap-2 text-sm font-medium">
                    <span>Foto kos (maks. {{ maxPhotos }}, 5 MB per foto)</span>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="(photo, index) in photos"
                            :key="`${photo.name}-${index}`"
                            class="inline-flex items-center gap-2 rounded-full bg-muted px-3 py-1 text-xs"
                        >
                            {{ photo.name }}
                            <button
                                type="button"
                                :aria-label="`Hapus ${photo.name}`"
                                @click="photos.splice(index, 1)"
                            >
                                <X class="inline size-[1em] align-[-0.125em]" aria-hidden="true" />
                            </button>
                        </span>
                        <button
                            v-if="photos.length < maxPhotos"
                            type="button"
                            class="rounded-full border px-3 py-1 text-xs"
                            @click="photoInput?.click()"
                        >
                            Tambah foto
                        </button>
                    </div>
                    <input
                        ref="photoInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        hidden
                        @change="pickPhotos"
                    />
                </div>
                <button
                    type="submit"
                    :disabled="submitting"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50 justify-self-end"
                >
                    {{ submitting ? 'Mengirim...' : 'Kirim untuk ditinjau' }}
                </button>
        </form>
    </section>
</template>
