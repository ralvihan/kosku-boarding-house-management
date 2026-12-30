<script setup>
import { ClipboardList } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import { Eye } from '@lucide/vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import { notify } from '@/lib/toast';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah } from '@/services/format';
import { periode, tanggal } from '@/lib/waktu';

const props = defineProps({ kosId: { type: Number, required: true }, requests: { type: Array, required: true }, role: { type: String, required: true } });
const base = `/kos/${props.kosId}`;
const daftar = `/properties/${usePage().props.currentKos?.slug ?? props.kosId}/approvals`;
// /approvals/{sumber}/{id} = halaman detail satu pengajuan.
const halaman = usePage().url.split('?')[0].match(/\/approvals\/(request|adjustment|invite)\/(\d+)$/);
const requests = ref([...props.requests]);
const adjustments = ref([]);
const invites = ref([]);
const loading = ref(true);
const error = ref('');
const message = ref('');
const busy = ref(false);
const aktif = ref(null);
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
    if (!halaman) return;
    const row = rows.value.find((r) => r.sumber === halaman[1] && r.data.id === Number(halaman[2]));
    if (row) buka(row);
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
// Isi detail per jenis pengajuan: hanya data yang memang dikirim server.
const detail = computed(() => {
    if (!aktif.value) return [];
    const { sumber, data: d, kamar } = aktif.value;
    if (sumber === 'invite') {
        return [
            { judul: 'Kontak', isi: [['Email', d.email], ['Nomor HP', d.phone]] },
            { judul: 'Rencana sewa', isi: [['Kamar dipilih', kamar], ['Tanggal masuk', tanggal(d.start_date)], ['Periode bayar', siklus[d.billing_cycle]],
                ['Jenis sewa', d.lease_type === 'fixed' ? `Kontrak ${d.months} ${satuan[d.billing_cycle]}` : 'Lanjut otomatis']] },
            { judul: 'Catatan', isi: [['Dari calon penghuni', d.note, true]] },
        ];
    }
    if (sumber === 'adjustment') {
        const minta = d.type === 'extend' ? ['Bayar paling lambat', tanggal(d.promised_date)]
            : d.type === 'reduce' ? ['Nominal potongan', rupiah(d.amount)] : ['Permintaan', 'Tagihan dibebaskan'];
        return [
            { judul: 'Tagihan', isi: [['Periode', periode(d.period)], minta] },
            { judul: 'Alasan', isi: [['Alasan pengajuan', d.reason, true], ['Diajukan oleh', d.requested_by]] },
        ];
    }
    if (d.type === 'move') return [{ judul: 'Pindah kamar', isi: [['Kamar sekarang', kamar], ['Kamar tujuan', d.target_room_number], ['Tipe tujuan', d.target_type_name]] }];
    if (d.type === 'renew') return [{ judul: 'Perpanjangan', isi: [['Tambahan durasi', `${d.requested_months} bulan`]] }];
    return [{ judul: 'Keluar kos', isi: [['Tanggal keluar', tanggal(d.requested_end_date)]] }];
});

const bolehPutuskan = computed(() => aktif.value && (aktif.value.sumber !== 'adjustment' || props.role === 'owner'));

function buka(row) {
    error.value = '';
    const target = row.data.target_rooms?.find((r) => r.id === row.data.target_room_id);
    Object.assign(form, { price: '', room: target?.id ?? '', note: '', override: false, due: 1, deposit: '' });
    aktif.value = row;
}
async function putuskan(approve) {
    const { sumber, data } = aktif.value;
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
        notify(approve ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.');
        router.visit(daftar);
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head :title="halaman ? 'Detail pengajuan' : 'Persetujuan'" />
    <main v-if="!halaman" class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Flash v-model="message" />
        <Flash v-model="error" tone="bad" />

        <section class="rounded-xl border bg-card p-5">
            <DataTable :items="rows" :search-keys="['jenis', 'penghuni', 'kamar', 'rincian']" filter-key="sumber" :filters="[{ value: 'invite', label: 'Penghuni baru' }, { value: 'request', label: 'Pengajuan sewa' }, { value: 'adjustment', label: 'Keringanan' }]" search-placeholder="Cari penghuni atau kamar..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full min-w-[800px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr><th class="p-3">Jenis pengajuan</th><th class="p-3">Penghuni</th><th class="p-3">Kamar</th><th class="p-3">Rincian</th><th class="p-3">Alasan / catatan</th><th class="p-3">Tanggal diajukan</th><th class="p-3 text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in baris" :key="row.key" class="border-b last:border-0">
                            <td class="p-3 font-medium">{{ row.jenis }}</td>
                            <td class="p-3"><Potong :teks="row.penghuni" :maks="20" /></td>
                            <td class="p-3"><Potong :teks="row.kamar" :maks="10" /></td>
                            <td class="p-3"><Potong :teks="row.rincian" :maks="36" /></td>
                            <td class="p-3"><Potong :teks="row.alasan || '-'" :maks="30" /></td>
                            <td class="p-3">{{ tanggal(row.diajukan) }}</td>
                            <td class="p-3 text-right">
                                <Link :href="`${daftar}/${row.sumber}/${row.data.id}`" class="icon-action" title="Lihat detail" :aria-label="`Lihat detail ${row.jenis} ${row.penghuni}`">
                                    <Eye class="size-4" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td colspan="7" class="p-6 text-center text-muted-foreground"><DataKosong :ikon="ClipboardList">{{ loading ? 'Memuat…' : 'Tidak ada pengajuan yang menunggu keputusan.' }}</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
        </section>

    </main>
    <main v-else class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="daftar" :jejak="[{ label: aktif ? `${aktif.jenis} ${aktif.penghuni}` : 'Detail pengajuan' }]" />
        <section class="w-full space-y-5 rounded-xl border bg-card p-6">
            <template v-if="aktif">
                    <header class="border-b pb-4">
                        <h2 class="text-lg font-semibold">{{ aktif.penghuni }}</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Kamar {{ aktif.kamar || '-' }} · Diajukan {{ tanggal(aktif.diajukan) }}</p>
                        <span class="mt-2 inline-block rounded-full bg-primary/10 px-3 py-1 text-xs font-medium text-primary">{{ aktif.jenis }}</span>
                    </header>

                    <section v-for="bagian in detail" :key="bagian.judul" class="space-y-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ bagian.judul }}</h3>
                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div v-for="[label, value, lebar] in bagian.isi" :key="label" :class="{ 'sm:col-span-2': lebar }">
                                <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                                <dd class="mt-0.5 break-words font-medium">{{ value || '-' }}</dd>
                            </div>
                        </dl>
                    </section>

                    <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
                    <p v-if="!bolehPutuskan" class="text-sm text-muted-foreground">Menunggu keputusan pemilik.</p>
                    <form v-else class="grid gap-3 text-sm" @submit.prevent="putuskan(true)">
                        <template v-if="aktif.sumber === 'invite'">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-1">Jatuh tempo (tanggal 1–28)
                                    <input data-isi="angka" v-model.number="form.due" type="number" min="1" max="28" required class="min-h-10 w-full rounded-lg border bg-background px-3" /></label>
                                <label class="grid gap-1">Deposit (Rp)
                                    <InputRupiah v-model="form.deposit" class="w-full" /></label>
                            </div>
                        </template>
                        <template v-if="aktif.sumber === 'request'">
                            <label v-if="aktif.data.type === 'move'" class="grid gap-1">Kamar tujuan
                                <select v-model="form.room" required class="min-h-10 w-full rounded-lg border bg-background px-3">
                                    <option value="" disabled>Pilih kamar</option>
                                    <option v-for="r in aktif.data.target_rooms" :key="r.id" :value="r.id">{{ r.number }}</option>
                                </select></label>
                            <template v-if="aktif.data.type === 'renew'">
                                <label class="grid gap-1">Harga baru (kosongkan kalau tetap)
                                    <InputRupiah v-model="form.price" class="w-full" /></label>
                                <label class="flex items-center gap-2">
                                    <input v-model="form.override" type="checkbox" /> Setujui meski ada tagihan terlambat</label>
                            </template>
                            <label class="grid gap-1">Catatan (opsional)
                                <input v-model="form.note" maxlength="255" class="min-h-10 w-full rounded-lg border bg-background px-3" /></label>
                            <p v-if="aktif.data.type === 'checkout'" class="text-muted-foreground">Ini hanya menetapkan tanggal keluar. Akhiri sewa di Daftar penghuni saat penghuni benar-benar keluar.</p>
                        </template>
                        <div class="grid grid-cols-2 gap-2 border-t pt-4">
                            <button type="button" :disabled="busy" class="min-h-10 rounded-full border border-destructive/50 px-4 text-destructive disabled:opacity-50" @click="putuskan(false)">Tolak</button>
                            <button type="submit" :disabled="busy" class="min-h-10 rounded-full bg-primary px-4 text-primary-foreground disabled:opacity-50">Setujui</button>
                        </div>
                    </form>
                </template>
            <p v-else class="text-sm text-muted-foreground">{{ loading ? 'Memuat…' : error || 'Pengajuan tidak ditemukan atau sudah diputuskan.' }}</p>
        </section>
    </main>
</template>
