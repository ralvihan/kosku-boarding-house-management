<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Kos = {
    id: number;
    name: string;
    description: string | null;
    address: string;
    city: string;
    district: string | null;
    gender_type: string;
    rules: string | null;
    facilities: string[];
    contact_phone: string | null;
    latitude: number | null;
    longitude: number | null;
};

const props = defineProps<{ kos: Kos; role: string }>();
const form = reactive({
    name: props.kos.name,
    description: props.kos.description ?? '',
    address: props.kos.address,
    city: props.kos.city,
    district: props.kos.district ?? '',
    gender_type: props.kos.gender_type,
    rules: props.kos.rules ?? '',
    facilities: props.kos.facilities.join(', '),
    contact_phone: props.kos.contact_phone ?? '',
    latitude: props.kos.latitude === null ? '' : String(props.kos.latitude),
    longitude: props.kos.longitude === null ? '' : String(props.kos.longitude),
});
const saving = ref(false);
const error = ref('');
const message = ref('');

async function save() {
    error.value = '';
    message.value = '';
    if ((form.latitude === '') !== (form.longitude === '')) {
        error.value =
            'Isi latitude dan longitude bersama-sama, atau kosongkan keduanya.';
        return;
    }

    saving.value = true;
    try {
        await api.put(`/kos/${props.kos.id}`, {
            ...form,
            facilities: form.facilities
                .split(',')
                .map((facility) => facility.trim())
                .filter(Boolean),
            latitude: form.latitude === '' ? null : Number(form.latitude),
            longitude: form.longitude === '' ? null : Number(form.longitude),
        });
        message.value = 'Data kos berhasil disimpan.';
        router.reload({ only: ['kos'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Perubahan data kos gagal disimpan.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Head :title="`Pengaturan ${kos.name}`" />

    <main class="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-8">
        <header>
            <Link :href="`/kos/${kos.id}/dashboard`" class="text-sm underline">
                Ringkasan kos
            </Link>
            <h1 class="mt-2 text-2xl font-semibold">Pengaturan kos</h1>
            <p class="text-sm text-muted-foreground">{{ kos.name }}</p>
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

        <form
            class="grid gap-4 rounded-xl border bg-card p-5"
            @submit.prevent="save"
        >
            <h2 class="font-semibold">Informasi properti</h2>
            <label class="grid gap-1 text-sm">
                Nama kos
                <input
                    v-model="form.name"
                    required
                    maxlength="150"
                    class="min-h-10 rounded-md border bg-background px-3"
                />
            </label>
            <label class="grid gap-1 text-sm">
                Deskripsi
                <textarea
                    v-model="form.description"
                    maxlength="20000"
                    rows="3"
                    class="rounded-md border bg-background p-3"
                />
            </label>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="grid gap-1 text-sm">
                    Alamat
                    <input
                        v-model="form.address"
                        required
                        maxlength="255"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Kota
                    <input
                        v-model="form.city"
                        required
                        maxlength="100"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Kecamatan
                    <input
                        v-model="form.district"
                        maxlength="100"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Jenis kos
                    <select
                        v-model="form.gender_type"
                        class="min-h-10 rounded-md border bg-background px-3"
                    >
                        <option value="putra">Putra</option>
                        <option value="putri">Putri</option>
                        <option value="campur">Campur</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm">
                    Nomor kontak
                    <input
                        v-model="form.contact_phone"
                        maxlength="20"
                        inputmode="tel"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Fasilitas (pisahkan dengan koma)
                    <input
                        v-model="form.facilities"
                        maxlength="2000"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
            </div>
            <label class="grid gap-1 text-sm">
                Peraturan kos
                <textarea
                    v-model="form.rules"
                    maxlength="20000"
                    rows="3"
                    class="rounded-md border bg-background p-3"
                />
            </label>

            <fieldset class="grid gap-3 rounded-lg border p-4">
                <legend class="px-1 text-sm font-medium">
                    Lokasi peta (opsional)
                </legend>
                <p class="text-xs text-muted-foreground">
                    Koordinat digunakan untuk rekomendasi jarak di halaman
                    publik.
                </p>
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="grid gap-1 text-sm">
                        Latitude
                        <input
                            v-model="form.latitude"
                            type="number"
                            step="any"
                            min="-90"
                            max="90"
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Longitude
                        <input
                            v-model="form.longitude"
                            type="number"
                            step="any"
                            min="-180"
                            max="180"
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                </div>
            </fieldset>

            <button
                type="submit"
                :disabled="saving"
                class="min-h-10 w-fit rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
            >
                {{ saving ? 'Menyimpan…' : 'Simpan perubahan' }}
            </button>
        </form>
    </main>
</template>
