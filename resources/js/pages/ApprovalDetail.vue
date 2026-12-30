<script setup>
import Jejak from '@/components/Jejak.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah } from '@/services/format';
import { periode, tanggal } from '@/lib/waktu';

const props = defineProps({ kosId: { type: Number, required: true }, jenis: { type: String, required: true }, id: { type: Number, required: true }, role: { type: String, required: true } });
const base = `/kos/${props.kosId}`;
const requests = ref([]);
const adjustments = ref([]);
const invites = ref([]);
const loading = ref(true);
const error = ref('');
const busy = ref(false);
const sumber = { penghuni: 'invite', sewa: 'request', keringanan: 'adjustment' }[props.jenis];
const aktif = computed(() => rows.value.find((r) => r.sumber === sumber && r.data.id === props.id) ?? null);
const meninjau = ref(false);
const form = reactive({ price: '', room: '', note: '', override: false, due: 1, deposit: '' });

async function load() {
    try {
        const [r, a, i] = await Promise.all([
            api.get(`${base}/requests?status=pending`),
            api.get(`${base}/adjustments?status=pending`),
            api.get(`${base}/resident-invites`),
        ]);
        requests.value = r;
        adjustments.value = a;
        invites.value = i.invites.filter((x) => x.status === 'submitted');
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}
onMounted(async () => {
    await load();
    const target = aktif.value?.data.target_rooms?.find((r) => r.id === aktif.value.data.target_room_id);
    form.room = target?.id ?? '';
});

const nama = { move: 'Pindah kamar', renew: 'Perpanjang sewa', checkout: 'Keluar kos', extend: 'Tunda bayar', reduce: 'Potongan tagihan' };
const rows = computed(() => [
    ...invites.value.map((i) => ({
        key: `i${i.id}`, sumber: 'invite', data: i, jenis: 'Penghuni baru', penghuni: i.name || i.email, kamar: i.room_number,
        rincian: `Masuk ${tanggal(i.start_date)}${i.lease_type === 'fixed' ? `, durasi ${i.months}` : ''} · ${i.phone}`,
        alasan: i.note, diajukan: i.created_at,
    })),
    ...requests.value.map((r) => ({
        key: `r${r.id}`, sumber: 'request', data: r, jenis: nama[r.type], penghuni: r.resident_name, kamar: r.room_number,
        rincian: r.type === 'move' ? `Ke kamar ${r.target_room_number} (${r.target_type_name})` : r.type === 'renew' ? `${r.requested_months} bulan` : `Keluar ${tanggal(r.requested_end_date)}`,
        alasan: null, diajukan: r.created_at,
    })),
    ...adjustments.value.map((a) => ({
        key: `a${a.id}`, sumber: 'adjustment', data: a, jenis: nama[a.type] ?? 'Pembebasan tagihan', penghuni: a.resident_name, kamar: a.room_number,
        rincian: `Tagihan ${periode(a.period)}: ${a.type === 'extend' ? `bayar sampai ${tanggal(a.promised_date)}` : a.type === 'reduce' ? `potongan ${rupiah(a.amount)}` : 'dibebaskan'}`,
        alasan: a.reason, diajukan: a.created_at,
    })),
]);

const siklus = { daily: 'Harian', weekly: 'Mingguan', monthly: 'Bulanan', yearly: 'Tahunan' };
const satuan = { daily: 'hari', weekly: 'minggu', monthly: 'bulan', yearly: 'tahun' };
const detail = computed(() => {
    if (!aktif.value) return [];
    const { sumber, data: d, penghuni, kamar, jenis, diajukan } = aktif.value;
    const umum = [['Jenis', jenis], ['Penghuni', penghuni], [sumber === 'invite' ? 'Kamar dipilih' : 'Kamar sekarang', kamar], ['Diajukan', tanggal(diajukan)]];
    if (sumber === 'invite') {
        return [...umum, ['Email', d.email], ['No. HP', d.phone], ['Tanggal masuk', tanggal(d.start_date)], ['Periode sewa', siklus[d.billing_cycle]],
            ['Jenis sewa', d.lease_type === 'fixed' ? `Kontrak ${d.months} ${satuan[d.billing_cycle]}` : 'Lanjut otomatis'], ['Catatan', d.note]];
    }
    if (sumber === 'adjustment') {
        return [...umum, ['Tagihan', periode(d.period)], d.type === 'extend' ? ['Bayar paling lambat', tanggal(d.promised_date)] : ['Nominal potongan', rupiah(d.amount)],
            ['Alasan', d.reason], ['Diajukan oleh', d.requested_by]];
    }
    if (d.type === 'move') return [...umum, ['Kamar tujuan', d.target_room_number], ['Tipe tujuan', d.target_type_name]];
    if (d.type === 'renew') return [...umum, ['Perpanjangan', `${d.requested_months} bulan`]];
    return [...umum, ['Tanggal keluar', tanggal(d.requested_end_date)]];
});

async function putuskan(approve) {
    const { data } = aktif.value;
    busy.value = true;
    error.value = '';
    try {
        if (sumber === 'invite') {
            await api.post(`${base}/resident-invites/${data.id}/decide`, { approve, due_day: form.due || 1, deposit_amount: form.deposit || 0 });
        } else if (sumber === 'adjustment') {
            await api.post(`${base}/adjustments/${data.id}/decide`, { approve });
        } else {
            await api.post(`${base}/requests/${data.id}/decide`, {
                approve,
                note: form.note,
                proposed_price: approve && form.price ? Number(form.price) : null,
                override: approve && form.override,
                room_id: form.room || null,
            });
        }
        router.visit(`${base}/approvals`);
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head title="Detail pengajuan" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="`/properties/${props.kosId}/approvals`" :jejak="[{ label: aktif ? `${aktif.jenis} ${aktif.penghuni}` : 'Detail pengajuan' }]" />
        <Flash v-model="error" tone="bad" />
        <p v-if="!aktif" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">{{ loading ? 'Memuat…' : 'Pengajuan ini tidak ditemukan atau sudah diputuskan.' }}</p>
        <template v-else>
            <section class="space-y-4 rounded-xl border bg-card p-5">
                <h2 class="font-semibold">{{ aktif.jenis }} · {{ aktif.penghuni }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                    <template v-for="[label, value] in detail" :key="label">
                        <dt class="text-muted-foreground">{{ label }}</dt>
                        <dd class="break-words">{{ value || '-' }}</dd>
                    </template>
                </dl>
                <p v-if="aktif.sumber === 'adjustment' && role !== 'owner'" class="text-sm text-muted-foreground">Menunggu keputusan pemilik.</p>
                <div v-else-if="!meninjau" class="flex justify-end">
                    <button type="button" class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground" @click="meninjau = true">Tinjau</button>
                </div>
                <form v-else class="grid gap-3 border-t pt-4 text-sm sm:grid-cols-2" @submit.prevent="putuskan(true)">
                        <template v-if="aktif.sumber === 'invite'">
                            <label class="grid gap-1">Jatuh tempo (tanggal 1–28)
                                <input data-isi="angka" v-model.number="form.due" type="number" min="1" max="28" required class="min-h-10 rounded-md border bg-background px-3" /></label>
                            <label class="grid gap-1">Deposit (Rp)
                                <InputRupiah v-model="form.deposit" /></label>
                        </template>
                        <template v-if="aktif.sumber === 'request'">
                            <label v-if="aktif.data.type === 'move'" class="grid gap-1">Kamar tujuan
                                <select v-model="form.room" required class="min-h-10 rounded-md border bg-background px-3">
                                    <option value="" disabled>Pilih kamar</option>
                                    <option v-for="r in aktif.data.target_rooms" :key="r.id" :value="r.id">{{ r.number }}</option>
                                </select></label>
                            <label v-if="aktif.data.type === 'renew'" class="grid gap-1">Harga baru (kosongkan kalau tetap)
                                <InputRupiah v-model="form.price" /></label>
                            <label v-if="aktif.data.type === 'renew'" class="flex items-center gap-2">
                                <input v-model="form.override" type="checkbox" /> Setujui meski ada tagihan terlambat</label>
                            <label class="grid gap-1">Catatan (opsional)
                                <input v-model="form.note" maxlength="255" class="min-h-10 rounded-md border bg-background px-3" /></label>
                            <p v-if="aktif.data.type === 'checkout'" class="text-muted-foreground">Ini hanya menetapkan tanggal keluar. Akhiri sewa di Daftar penghuni saat penghuni benar-benar keluar.</p>
                        </template>
                        <div class="flex justify-end gap-2 sm:col-span-2">
                        <button type="button" :disabled="busy" class="min-h-10 rounded-full border px-5" @click="putuskan(false)">Tolak</button>
                        <button type="submit" :disabled="busy" class="min-h-10 rounded-full bg-primary px-5 text-primary-foreground disabled:opacity-50">Setujui</button>
                    </div>
                </form>
            </section>
        </template>
    </main>
</template>


