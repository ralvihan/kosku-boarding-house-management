<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import { sessionApi as api } from '@/services/sessionApi';
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps<{
    paket: { id: number; title: string; description: string; banner_url: string | null; price: number; duration_days: number; is_active: boolean } | null;
}>();

const form = reactive({
    title: props.paket?.title ?? '',
    description: props.paket?.description ?? '',
    price: props.paket?.price ?? '',
    duration_days: props.paket?.duration_days ?? 30,
    is_active: props.paket?.is_active ?? true,
});
const banner = ref<File | null>(null);
const preview = ref(props.paket?.banner_url ?? '');
const error = ref('');
const sibuk = ref(false);
const judul = props.paket ? 'Ubah paket iklan' : 'Tambah paket iklan';
const field = 'min-h-10 rounded-md border bg-background px-3 font-normal';

function pilih(event: Event) {
    banner.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    preview.value = banner.value ? URL.createObjectURL(banner.value) : (props.paket?.banner_url ?? '');
}

async function simpan() {
    sibuk.value = true;
    error.value = '';
    const data = new FormData();
    data.append('title', form.title);
    data.append('description', form.description);
    data.append('price', String(form.price));
    data.append('duration_days', String(form.duration_days));
    data.append('is_active', form.is_active ? '1' : '0');
    if (banner.value) data.append('banner', banner.value);

    try {
        await api.upload(props.paket ? `/admin/promo-packages/${props.paket.id}` : '/admin/promo-packages', data);
        router.visit('/admin/promotions/packages');
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Paket gagal disimpan.';
    } finally {
        sibuk.value = false;
    }
}
</script>

<template>
    <Head :title="judul" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak href="/admin/promotions/packages" :jejak="[{ label: judul }]" />
        <Flash v-model="error" tone="bad" />
        <form class="grid gap-4 rounded-xl border bg-card p-5 text-sm font-medium sm:grid-cols-2" @submit.prevent="simpan">
            <label class="grid gap-1 sm:col-span-2">Judul iklan
                <input v-model="form.title" maxlength="100" required :class="field" /></label>
            <label class="grid gap-1 sm:col-span-2">Deskripsi
                <textarea v-model="form.description" maxlength="255" rows="3" required class="rounded-md border bg-background p-3 font-normal" /></label>
            <label class="grid gap-1">Harga (Rp)
                <InputRupiah v-model="form.price" required /></label>
            <label class="grid gap-1">Durasi (hari)
                <input v-model.number="form.duration_days" type="number" min="1" max="365" required :class="field" /></label>
            <label class="grid gap-2 sm:col-span-2">Banner iklan (JPG, PNG, WEBP; maks. 3 MB; rasio 3:1)
                <input type="file" accept=".jpg,.jpeg,.png,.webp" :required="!paket" @change="pilih" />
                <img v-if="preview" :src="preview" alt="Pratinjau banner" class="aspect-[3/1] w-full max-w-xl rounded-xl object-cover" /></label>
            <label class="flex items-center gap-2 sm:col-span-2"><input v-model="form.is_active" type="checkbox" /> Aktif (bisa dibeli pemilik kos)</label>
            <div class="flex justify-end sm:col-span-2">
                <button type="submit" :disabled="sibuk" class="min-h-10 rounded-full bg-primary px-5 text-primary-foreground disabled:opacity-50">Simpan</button>
            </div>
        </form>
    </main>
</template>
