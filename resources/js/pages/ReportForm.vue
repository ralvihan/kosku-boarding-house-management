<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Jejak from '@/components/Jejak.vue';
import Flash from '@/components/kosku/Flash.vue';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps<{ kosId: number }>();
const title = ref('');
const body = ref('');
const files = ref<File[]>([]);
const busy = ref(false);
const error = ref('');

function pilih(event: Event) {
    const input = event.target as HTMLInputElement;
    const dipilih = Array.from(input.files ?? []);
    error.value = '';
    if (dipilih.length > 5 || dipilih.some((f) => f.size > 20 * 1024 * 1024)) {
        error.value = 'Maksimal 5 berkas, masing-masing 20 MB.';
        input.value = '';
        files.value = [];
        return;
    }
    files.value = dipilih;
}

async function kirim() {
    busy.value = true;
    error.value = '';
    const form = new FormData();
    form.append('title', title.value);
    form.append('body', body.value);
    files.value.forEach((f) => form.append('files[]', f));
    try {
        await api.upload(`/kos/${props.kosId}/reports`, form);
        router.visit(`/properties/${props.kosId}/reports`);
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Aduan tidak dapat dikirim.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head title="Buat aduan" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="`/properties/${kosId}/reports`" :jejak="[{ label: 'Buat aduan' }]" />
        <Flash v-model="error" tone="bad" />
        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Buat aduan</h2>
            <form class="grid gap-3" @submit.prevent="kirim">
                <label class="grid gap-1 text-sm">Judul
                    <input v-model="title" required maxlength="150" class="min-h-10 rounded-md border bg-background px-3" />
                </label>
                <label class="grid gap-1 text-sm">Keterangan
                    <textarea v-model="body" required maxlength="5000" rows="5" class="rounded-md border bg-background p-3" />
                </label>
                <label class="grid gap-1 text-sm">Foto atau video (maks. 5 berkas, 20 MB per berkas)
                    <input type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" class="rounded-md border bg-background p-2" @change="pilih" />
                </label>
                <button type="submit" :disabled="busy" class="min-h-10 w-fit justify-self-end rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50">
                    {{ busy ? 'Mengirim…' : 'Kirim aduan' }}
                </button>
            </form>
        </section>
    </main>
</template>
