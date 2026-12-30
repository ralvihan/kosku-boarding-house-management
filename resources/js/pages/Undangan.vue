<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah } from '@/services/format';

const props = defineProps({ token: { type: String, required: true }, invite: { type: Object, required: true } });
const form = reactive({
    room_id: props.invite.rooms?.length === 1 ? props.invite.rooms[0].id : '',
    start_date: '',
    billing_cycle: props.invite.cycles?.[0] ?? 'monthly',
    lease_type: 'monthly',
    months: 1,
    phone: '',
    note: '',
});
const labels = { daily: 'Harian', weekly: 'Mingguan', monthly: 'Bulanan', yearly: 'Tahunan' };
const units = { daily: 'hari', weekly: 'minggu', monthly: 'bulan', yearly: 'tahun' };
const short = computed(() => ['daily', 'weekly'].includes(form.billing_cycle));
const sent = ref(false);
const busy = ref(false);
const error = ref('');
const pesan = {
    wrong_account: 'Undangan ini bukan untuk akun ini.',
    invalid: 'Link undangan tidak valid atau sudah kedaluwarsa.',
    submitted: 'Data sudah dikirim. Tunggu persetujuan pemilik kos.',
    approved: 'Pengajuan sudah disetujui.',
};

async function kirim() {
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/invitations/${props.token}`, form);
        sent.value = true;
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head title="Undangan penghuni" />
    <main class="mx-auto w-full max-w-lg space-y-4 p-4 md:p-8">
        <section v-if="sent || invite.state !== 'form'" class="space-y-3 rounded-xl border bg-card p-5">
            <p>{{ sent ? pesan.submitted : pesan[invite.state] }}</p>
            <div class="flex gap-4 text-sm">
                <Link href="/dashboard" class="underline">Ke Dashboard</Link>
                <Link v-if="invite.state === 'wrong_account'" href="/logout" method="post" as="button" class="underline">Ganti akun</Link>
            </div>
            <p v-if="invite.state === 'wrong_account'" class="text-sm text-muted-foreground">Setelah keluar, buka lagi link dari pemilik kos.</p>
        </section>
        <form v-else class="grid gap-3 rounded-xl border bg-card p-5 text-sm" @submit.prevent="kirim">
            <h1 class="text-lg font-semibold">Daftar penghuni {{ invite.kos_name }}</h1>
            <p v-if="error" role="alert" class="text-destructive">{{ error }}</p>
            <label class="grid gap-1">Kamar
                <select v-model="form.room_id" required class="min-h-10 rounded-md border bg-background px-3">
                    <option value="" disabled>Pilih kamar</option>
                    <option v-for="r in invite.rooms" :key="r.id" :value="r.id">{{ r.number }} ({{ r.type_name }}, {{ rupiah(r.price_monthly) }}/bulan)</option>
                </select></label>
            <label class="grid gap-1">Periode sewa
                <select v-model="form.billing_cycle" class="min-h-10 rounded-md border bg-background px-3">
                    <option v-for="c in invite.cycles" :key="c" :value="c">{{ labels[c] }}</option>
                </select></label>
            <label v-if="!short" class="grid gap-1">Jenis sewa
                <select v-model="form.lease_type" class="min-h-10 rounded-md border bg-background px-3">
                    <option value="monthly">Lanjut otomatis</option>
                    <option value="fixed">Kontrak</option>
                </select></label>
            <label v-if="short || form.lease_type === 'fixed'" class="grid gap-1">Durasi ({{ units[form.billing_cycle] }})
                <input data-isi="angka" v-model.number="form.months" type="number" min="1" max="60" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label class="grid gap-1">Tanggal masuk
                <input v-model="form.start_date" type="date" required class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label class="grid gap-1">No. HP
                <input data-isi="telepon" v-model="form.phone" type="tel" required maxlength="20" class="min-h-10 rounded-md border bg-background px-3" /></label>
            <label class="grid gap-1">Catatan (opsional)
                <input v-model="form.note" maxlength="255" class="min-h-10 rounded-md border bg-background px-3" /></label>
            <button :disabled="busy" class="min-h-10 justify-self-end rounded-full bg-primary px-4 text-primary-foreground disabled:opacity-50">Kirim</button>
        </form>
    </main>
</template>
