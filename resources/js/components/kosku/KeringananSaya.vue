<script setup>
import { CircleCheck } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah } from '@/services/format';

const props = defineProps({ kosId: { type: Number, required: true }, invoices: { type: Array, required: true } });
const form = reactive({ invoice: '', type: 'extend', date: '', amount: '', reason: '' });
const list = ref([]);
const error = ref('');
const busy = ref(false);
const open = computed(() => props.invoices.filter((i) => ['unpaid', 'partial', 'pending_verification'].includes(i.status)));
const bulan = (p) => new Date(`${String(p).slice(0, 7)}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
const status = { pending: 'Menunggu', approved: 'Disetujui', rejected: 'Ditolak' };

async function load() {
    try {
        list.value = await api.get(`/kos/${props.kosId}/my/adjustments`);
    } catch (e) {
        error.value = e.message;
    }
}
async function kirim() {
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/kos/${props.kosId}/my/invoices/${form.invoice}/adjust`, {
            type: form.type,
            promised_date: form.type === 'extend' ? form.date : null,
            amount: form.type === 'reduce' ? Number(form.amount) : null,
            reason: form.reason,
        });
        Object.assign(form, { invoice: '', date: '', amount: '', reason: '' });
        await load();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
onMounted(load);
</script>

<template>
    <section class="space-y-3 rounded-xl border bg-card p-5">
        <h2 class="font-semibold">Ajukan keringanan</h2>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <form v-if="open.length" class="grid gap-3 sm:grid-cols-2" @submit.prevent="kirim">
            <label class="grid gap-1 text-sm">Tagihan
                <select v-model="form.invoice" required class="min-h-10 rounded-md border bg-background px-3">
                    <option value="" disabled>Pilih tagihan</option>
                    <option v-for="i in open" :key="i.id" :value="i.id">{{ bulan(i.period) }}</option>
                </select></label>
            <label class="grid gap-1 text-sm">Jenis
                <select v-model="form.type" class="min-h-10 rounded-md border bg-background px-3">
                    <option value="extend">Tambah waktu bayar</option>
                    <option value="reduce">Potongan</option>
                </select></label>
            <label v-if="form.type === 'extend'" class="grid gap-1 text-sm">Bayar paling lambat
                <input v-model="form.date" type="date" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label v-else class="grid gap-1 text-sm">Nominal potongan
                <input data-isi="angka" v-model="form.amount" type="number" min="1" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label class="grid gap-1 text-sm">Alasan
                <input v-model.trim="form.reason" maxlength="255" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <button :disabled="busy" class="min-h-10 justify-self-start rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50">Kirim ajuan</button>
        </form>
        <div v-else class="text-sm text-muted-foreground"><DataKosong :ikon="CircleCheck">Tidak ada tagihan yang belum lunas.</DataKosong></div>
        <ul v-if="list.length" class="divide-y text-sm">
            <li v-for="a in list" :key="a.id" class="flex flex-wrap justify-between gap-2 py-2">
                <span>{{ bulan(a.period) }}: {{ a.type === 'extend' ? `tambah waktu sampai ${a.promised_date}` : a.type === 'reduce' ? `potongan ${rupiah(a.amount)}` : 'dibebaskan' }}</span>
                <strong>{{ status[a.status] }}</strong>
            </li>
        </ul>
    </section>
</template>
