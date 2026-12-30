<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah } from '@/services/format';

const props = defineProps({ kosId: { type: Number, required: true } });
const emit = defineEmits(['terkirim']);
const options = ref([]);
const target = ref('');
const tipe = ref('');
const types = computed(() => [...new Map(options.value.map((o) => [o.type_id, o])).values()]);
const rooms = computed(() => options.value.filter((o) => o.type_id === tipe.value));
watch(tipe, () => (target.value = ''));
const error = ref('');
const busy = ref(false);

onMounted(async () => {
    try {
        options.value = await api.get(`/kos/${props.kosId}/my/room-options`);
    } catch (e) {
        error.value = e.message;
    }
});
async function kirim() {
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/kos/${props.kosId}/my/requests`, { type: 'move', room_id: target.value });
        tipe.value = '';
        emit('terkirim');
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section v-if="options.length || error" class="space-y-3 rounded-xl border bg-card p-5">
        <h2 class="font-semibold">Pindah kamar</h2>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="kirim">
            <label class="grid gap-1 text-sm">Tipe kamar
                <select v-model="tipe" required class="min-h-10 rounded-md border bg-background px-3">
                    <option value="" disabled>Pilih tipe</option>
                    <option v-for="t in types" :key="t.type_id" :value="t.type_id">{{ t.type_name }}{{ t.same_type ? ' (tipe sekarang)' : `, ${rupiah(t.price_monthly)}/bulan` }}</option>
                </select></label>
            <label class="grid gap-1 text-sm">Nomor kamar
                <select v-model="target" required :disabled="!tipe" class="min-h-10 rounded-md border bg-background px-3">
                    <option value="" disabled>Pilih nomor</option>
                    <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.number }}</option>
                </select></label>
            <button :disabled="busy" class="min-h-10 rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50">Ajukan pindah</button>
        </form>
        <p class="text-sm text-muted-foreground">Pindah di tipe yang sama tidak mengubah harga. Kalau ganti tipe, harga baru berlaku untuk tagihan bulan depan. Riwayat tagihan lama tetap tersimpan.</p>
    </section>
</template>
