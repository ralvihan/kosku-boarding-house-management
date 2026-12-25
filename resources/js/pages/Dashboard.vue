<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

defineProps<{
    kos: Array<{
        id: number;
        name: string;
        city: string;
        status: string;
        role: string;
        alert_count: number;
    }>;
    requests: Array<{
        id: number;
        kos_name: string;
        city: string;
        status: string;
        review_note: string | null;
    }>;
    isPlatformAdmin: boolean;
}>();

const roleLabels: Record<string, string> = {
    owner: 'Pemilik',
    manager: 'Pengelola',
    resident: 'Penghuni',
};

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    pending: 'Menunggu verifikasi',
    verified: 'Terverifikasi',
    suspended: 'Ditangguhkan',
    rejected: 'Ditolak',
};

const canManageRooms = (role: string) => role === 'owner' || role === 'manager';
const error = ref('');
const message = ref('');
const inviteCode = ref('');
const generatedInvite = ref<{ kosId: number; code: string } | null>(null);
const submitting = ref(false);
const photos = ref<File[]>([]);
const failedPhotos = ref<Array<{ file: File; message: string }>>([]);
const failedPhotoKosId = ref<number | null>(null);
const photoInput = ref<HTMLInputElement | null>(null);
const maxPhotos = 8;
const form = reactive({
    name: '',
    description: '',
    address: '',
    city: '',
    district: '',
    gender_type: 'campur',
    contact_phone: '',
    latitude: '',
    longitude: '',
    rules: '',
    facilities: '',
});

function pickPhotos(event: Event) {
    const input = event.target as HTMLInputElement;

    for (const file of Array.from(input.files ?? [])) {
        if (photos.value.length >= maxPhotos) {
            error.value = `Maksimal ${maxPhotos} foto.`;
            break;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            error.value = `${file.name}: format harus JPG, PNG, atau WEBP.`;
            continue;
        }
        if (file.size > 5 * 1024 * 1024) {
            error.value = `${file.name}: ukuran maksimal 5 MB.`;
            continue;
        }
        photos.value.push(file);
    }

    input.value = '';
}

async function createKos() {
    error.value = '';
    message.value = '';
    submitting.value = true;

    try {
        const result = await api.post('/kos', {
            ...form,
            latitude: form.latitude === '' ? null : Number(form.latitude),
            longitude: form.longitude === '' ? null : Number(form.longitude),
            facilities: form.facilities
                .split(',')
                .map((facility) => facility.trim())
                .filter(Boolean),
        });
        Object.assign(form, {
            name: '',
            description: '',
            address: '',
            city: '',
            district: '',
            gender_type: 'campur',
            contact_phone: '',
            latitude: '',
            longitude: '',
            rules: '',
            facilities: '',
        });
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
            'Pengajuan terkirim. Kos akan aktif setelah ditinjau admin.';
        router.reload({ only: ['kos', 'requests'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan kos gagal dikirim.';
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
        router.reload({ only: ['kos', 'requests'] });
    }
    submitting.value = false;
}

async function acceptInvite() {
    error.value = '';

    try {
        const result = await api.post('/invites/accept', {
            code: inviteCode.value,
        });
        inviteCode.value = '';
        if (result?.id) router.visit(`/kos/${result.id}/rooms`);
        else router.reload({ only: ['kos', 'requests'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Kode undangan tidak dapat digunakan.';
    }
}

async function createInvite(kosId: number) {
    error.value = '';

    try {
        const result = await api.post(`/kos/${kosId}/invites`);
        generatedInvite.value = { kosId, code: result.code };
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Kode undangan gagal dibuat.';
    }
}
</script>

<template>
    <Head title="Dashboard KosKu" />

    <section class="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-8">
        <header>
            <h1 class="text-2xl font-semibold">Dashboard KosKu</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Pilih kos yang ingin kamu kelola.
            </p>
            <Link
                v-if="isPlatformAdmin"
                href="/admin/kos-requests"
                class="mt-3 inline-flex min-h-10 items-center rounded-full border px-5 text-sm font-medium"
            >
                Tinjau pengajuan kos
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

        <div v-if="kos.length" class="grid gap-4 md:grid-cols-2">
            <article
                v-for="item in kos"
                :key="item.id"
                class="rounded-xl border bg-card p-5 shadow-sm"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">
                            {{ item.name }}
                            <span
                                v-if="item.alert_count > 0"
                                class="ml-1 inline-flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 py-0.5 align-middle text-xs text-destructive-foreground"
                                :aria-label="`${item.alert_count} hal perlu ditindaklanjuti`"
                            >
                                {{
                                    item.alert_count > 99
                                        ? '99+'
                                        : item.alert_count
                                }}
                            </span>
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ item.city }} ·
                            {{ roleLabels[item.role] ?? item.role }}
                        </p>
                    </div>
                    <span class="rounded-full bg-muted px-3 py-1 text-xs">
                        {{ statusLabels[item.status] ?? item.status }}
                    </span>
                </div>
                <div v-if="canManageRooms(item.role)" class="mt-5">
                    <div class="flex flex-wrap gap-2">
                        <Link
                            :href="`/kos/${item.id}/rooms`"
                            class="inline-flex min-h-10 items-center rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground"
                        >
                            Kelola kamar
                        </Link>
                        <Link
                            :href="`/kos/${item.id}/tenancies`"
                            class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm font-medium"
                        >
                            Kelola penghuni
                        </Link>
                        <Link
                            :href="`/kos/${item.id}/billing`"
                            class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm font-medium"
                        >
                            Tagihan & pembayaran
                        </Link>
                        <Link
                            :href="`/kos/${item.id}/approvals`"
                            class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm font-medium"
                        >
                            Persetujuan
                        </Link>
                        <button
                            v-if="item.role === 'owner'"
                            type="button"
                            class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm font-medium"
                            @click="createInvite(item.id)"
                        >
                            Undang pengelola
                        </button>
                    </div>
                </div>
                <div
                    v-if="item.role === 'owner' || item.role === 'resident'"
                    class="mt-3 flex flex-wrap gap-3 text-sm"
                >
                    <Link :href="`/kos/${item.id}/residents`" class="underline">
                        Direktori penghuni
                    </Link>
                    <Link
                        v-if="item.role === 'resident'"
                        :href="`/kos/${item.id}/my-tenancy`"
                        class="underline"
                    >
                        Sewa saya
                    </Link>
                </div>
                <div class="mt-3 flex flex-wrap gap-3 text-sm">
                    <Link
                        v-if="item.role === 'owner' || item.role === 'manager'"
                        :href="`/kos/${item.id}/dashboard`"
                        class="underline"
                    >
                        Ringkasan kos
                    </Link>
                    <Link
                        v-if="item.role === 'owner'"
                        :href="`/kos/${item.id}/settings`"
                        class="underline"
                    >
                        Pengaturan kos
                    </Link>
                    <Link
                        v-if="item.role === 'owner'"
                        :href="`/kos/${item.id}/members`"
                        class="underline"
                    >
                        Pengelola
                    </Link>
                    <Link :href="`/kos/${item.id}/chat`" class="underline">
                        Obrolan
                    </Link>
                    <Link
                        :href="`/kos/${item.id}/announcements`"
                        class="underline"
                    >
                        Pengumuman
                    </Link>
                </div>
            </article>
        </div>

        <div
            v-else
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Akun ini belum terhubung dengan kos.
        </div>

        <div
            v-if="generatedInvite"
            class="rounded-xl border bg-card p-5"
            role="status"
        >
            <p class="text-sm font-medium">
                Kode undangan pengelola (berlaku 7 hari)
            </p>
            <code class="mt-2 block text-lg font-bold tracking-widest">
                {{ generatedInvite.code }}
            </code>
            <button
                type="button"
                class="mt-3 text-sm underline"
                @click="generatedInvite = null"
            >
                Tutup
            </button>
        </div>

        <div v-if="requests.length" class="rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Pengajuan kos</h2>
            <ul class="mt-3 space-y-3">
                <li
                    v-for="request in requests"
                    :key="request.id"
                    class="flex flex-wrap items-center justify-between gap-3 border-b pb-3 last:border-0"
                >
                    <span>
                        <strong>{{ request.kos_name }}</strong>
                        <span class="ml-2 text-sm text-muted-foreground">
                            {{ request.city }}
                        </span>
                        <span
                            v-if="request.review_note"
                            class="block text-sm text-muted-foreground"
                        >
                            {{ request.review_note }}
                        </span>
                    </span>
                    <span class="rounded-full bg-muted px-3 py-1 text-xs">
                        {{ statusLabels[request.status] ?? request.status }}
                    </span>
                </li>
            </ul>
        </div>

        <section class="rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Daftarkan kos baru</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Admin platform akan meninjau pengajuan sebelum akses pemilik dan
                penayangan publik diaktifkan.
            </p>
            <form
                class="mt-5 grid gap-4 md:grid-cols-2"
                @submit.prevent="createKos"
            >
                <label class="grid gap-1 text-sm font-medium">
                    Nama kos *
                    <input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Jenis kos
                    <select
                        v-model="form.gender_type"
                        class="min-h-10 rounded-md border px-3"
                    >
                        <option value="campur">Campur</option>
                        <option value="putra">Putra</option>
                        <option value="putri">Putri</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Alamat *
                    <input
                        v-model="form.address"
                        required
                        maxlength="255"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Kota *
                    <input
                        v-model="form.city"
                        required
                        maxlength="100"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Kecamatan
                    <input
                        v-model="form.district"
                        maxlength="100"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Nomor kontak
                    <input
                        v-model="form.contact_phone"
                        maxlength="20"
                        inputmode="tel"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium md:col-span-2">
                    Deskripsi
                    <textarea
                        v-model="form.description"
                        maxlength="2000"
                        rows="3"
                        class="rounded-md border p-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium md:col-span-2">
                    Peraturan kos
                    <textarea
                        v-model="form.rules"
                        rows="3"
                        class="rounded-md border p-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium md:col-span-2">
                    Fasilitas (pisahkan dengan koma)
                    <input
                        v-model="form.facilities"
                        maxlength="1500"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <div class="grid gap-2 text-sm font-medium md:col-span-2">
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
                                ×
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
                <label class="grid gap-1 text-sm font-medium">
                    Latitude
                    <input
                        v-model="form.latitude"
                        type="number"
                        step="any"
                        min="-90"
                        max="90"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Longitude
                    <input
                        v-model="form.longitude"
                        type="number"
                        step="any"
                        min="-180"
                        max="180"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="submitting"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50 md:col-span-2"
                >
                    {{ submitting ? 'Mengirim...' : 'Kirim untuk ditinjau' }}
                </button>
            </form>
        </section>

        <section class="rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Gabung ke kos</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Masukkan kode undangan pengelola dari pemilik kos.
            </p>
            <form
                class="mt-4 flex flex-wrap gap-3"
                @submit.prevent="acceptInvite"
            >
                <input
                    v-model="inviteCode"
                    required
                    maxlength="32"
                    autocomplete="off"
                    class="min-h-10 rounded-md border px-3 uppercase"
                    aria-label="Kode undangan"
                />
                <button
                    type="submit"
                    class="min-h-10 rounded-full border px-5 text-sm font-medium"
                >
                    Gabung ke kos
                </button>
            </form>
        </section>
    </section>
</template>
