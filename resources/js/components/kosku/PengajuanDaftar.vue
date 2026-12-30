<script setup>
import { ClipboardList, Plus } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Flash from '@/components/kosku/Flash.vue';
import LihatDetail from '@/components/kosku/LihatDetail.vue';
import Potong from '@/components/kosku/Potong.vue';
import { nada } from '@/lib/status';
import { periode, tanggal } from '@/lib/waktu';
import { rupiah } from '@/services/format';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps({
    kosId: { type: Number, required: true },
    requests: { type: Array, required: true },
    buat: { type: String, required: true },
});

const base = `/kos/${props.kosId}`;
const list = ref([...props.requests]);
const adjustments = ref([]);
const error = ref('');
const nama = { extend: 'Tunda bayar', reduce: 'Potongan tagihan', waive: 'Pembebasan tagihan', move: 'Pindah kamar', renew: 'Perpanjang sewa', checkout: 'Keluar kos' };
const keadaan = { pending: 'Menunggu', approved: 'Disetujui', rejected: 'Ditolak', cancelled: 'Dibatalkan' };

const rincianTagihan = (a) => {
    const isi = a.type === 'extend' ? `bayar sampai ${tanggal(a.promised_date)}` : a.type === 'reduce' ? `potongan ${rupiah(a.amount)}` : 'dibebaskan';
    return `Tagihan ${periode(a.period)}: ${isi}`;
};
const rincianSewa = (r) => {
    if (r.type === 'move') return `Ke kamar ${r.target_room_number ?? '-'} (${r.target_type_name ?? '-'})`;
    if (r.type === 'renew') return `${r.requested_months} bulan`;
    return `Tanggal ${tanggal(r.requested_end_date)}`;
};
const semua = computed(() => [
    ...adjustments.value.map((a) => ({ key: `a${a.id}`, type: a.type, status: a.status, dibuat: a.created_at ?? '', rincian: rincianTagihan(a), catatan: a.reason })),
    ...list.value.map((r) => ({ key: `r${r.id}`, type: r.type, status: r.status, dibuat: r.created_at ?? '', rincian: rincianSewa(r), catatan: r.note })),
]
    .map((p) => ({ ...p, jenis: nama[p.type] ?? p.type, label: keadaan[p.status] ?? p.status, waktu: p.dibuat ? tanggal(p.dibuat) : '-' }))
    .sort((a, b) => b.dibuat.localeCompare(a.dibuat)));

onMounted(async () => {
    try {
        [adjustments.value, list.value] = await Promise.all([api.get(`${base}/my/adjustments`), api.get(`${base}/my/requests`)]);
    } catch (e) {
        error.value = e.message;
    }
});
</script>

<template>
    <section class="rounded-3xl border bg-card p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">Daftar pengajuan</h2>
            <Link :href="buat" class="flex min-h-10 items-center gap-2 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground"><Plus class="size-4" />Buat pengajuan</Link>
        </div>
        <Flash v-model="error" tone="bad" />
        <DataTable v-if="semua.length" v-slot="{ items: baris }" :items="semua" :search-keys="['jenis', 'rincian', 'label']" filter-key="label" :filters="['Menunggu', 'Disetujui', 'Ditolak'].map((v) => ({ value: v, label: v }))" search-placeholder="Cari pengajuan...">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr><th class="p-3">Tanggal</th><th class="p-3">Jenis</th><th class="p-3">Rincian</th><th class="p-3">Status</th><th class="p-3 text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in baris" :key="p.key" class="border-b last:border-0">
                            <td class="p-3 whitespace-nowrap">{{ p.waktu }}</td>
                            <td class="p-3 font-medium whitespace-nowrap">{{ p.jenis }}</td>
                            <td class="p-3"><Potong :teks="p.rincian" :maks="40" /></td>
                            <td class="p-3"><span class="badge" :class="nada(p.status)">{{ p.label }}</span></td>
                            <td class="p-3 text-right"><LihatDetail :judul="p.jenis" :baris="[['Tanggal', p.waktu], ['Jenis', p.jenis], ['Rincian', p.rincian], ['Catatan', p.catatan || '-'], ['Status', p.label]]" /></td>
                        </tr>
                        <tr v-if="!baris.length"><td colspan="5" class="p-3 text-center text-muted-foreground">Tidak ada pengajuan yang cocok.</td></tr>
                    </tbody>
                </table>
            </div>
        </DataTable>
        <div v-else class="py-10 text-center text-sm text-muted-foreground"><DataKosong :ikon="ClipboardList">Belum ada pengajuan.</DataKosong></div>
    </section>
</template>
