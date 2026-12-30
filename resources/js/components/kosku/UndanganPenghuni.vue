<script setup>
import Flash from '@/components/kosku/Flash.vue';
import { onMounted, reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps({ kosId: { type: Number, required: true } });
const base = `/kos/${props.kosId}/resident-invites`;
const data = ref({ rooms: [], invites: [] });
const form = reactive({ email: '', room_id: '' });
const link = ref('');
const linkEmail = ref('');
const copied = ref(false);
const error = ref('');
const busy = ref(false);

async function load() {
    data.value = await api.get(base);
}
async function run(task) {
    busy.value = true;
    error.value = '';
    try {
        await task();
        await load();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
const buat = () =>
    run(async () => {
        const result = await api.post(base, { email: form.email, room_id: form.room_id || null });
        link.value = result.url;
        linkEmail.value = form.email;
        copied.value = false;
        form.email = '';
        form.room_id = '';
    });
const wa = () => `https://wa.me/?text=${encodeURIComponent(`Ini link pendaftaran penghuni untuk ${linkEmail.value} (berlaku 1 jam): ${link.value}`)}`;

onMounted(() => run(async () => {}));
</script>

<template>
    <section class="space-y-3 rounded-xl border bg-card p-5">
        <h2 class="font-semibold">Undang penghuni</h2>
        <Flash v-model="error" tone="bad" />
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="buat">
            <label class="grid gap-1 text-sm">Email calon penghuni
                <input v-model="form.email" type="email" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label class="grid gap-1 text-sm">Kamar
                <select v-model="form.room_id" class="min-h-10 rounded-md border bg-background px-3">
                    <option value="">Dipilih penghuni</option>
                    <option v-for="r in data.rooms" :key="r.id" :value="r.id">{{ r.number }} ({{ r.type_name }})</option>
                </select></label>
            <button :disabled="busy" class="ml-auto min-h-10 rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50">Buat link</button>
        </form>
        <div v-if="link" class="space-y-2 rounded-md border p-3 text-sm">
            <p class="break-all">{{ link }}</p>
            <div class="flex gap-3">
                <button type="button" class="underline" @click="salin">{{ copied ? 'Tersalin' : 'Salin' }}</button>
                <a :href="wa()" target="_blank" rel="noopener" class="underline">Kirim via WA</a>
            </div>
            <p class="text-muted-foreground">Link hanya tampil sekali. Kalau hilang, buat lagi (yang lama hangus).</p>
        </div>
    </section>
</template>
