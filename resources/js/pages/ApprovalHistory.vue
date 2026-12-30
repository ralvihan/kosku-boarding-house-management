<script setup lang="ts">
import { History } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import { tanggal } from '@/lib/waktu';

defineProps<{
    requests: Array<{
        id: number;
        kos_name: string;
        city: string;
        status: string;
        review_note: string | null;
        created_at: string;
        reviewed_at: string | null;
        has_appeal: boolean;
    }>;
}>();

const ringkas = (teks: string) => (teks.length > 40 ? `${teks.slice(0, 40).trimEnd()}...` : teks);
</script>

<template>
    <Head title="Riwayat persetujuan" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Riwayat persetujuan</h2>
            <DataTable :items="requests" :search-keys="['kos_name', 'city', 'review_note']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Disetujui' }, { value: 'rejected', label: 'Ditolak' }]" search-placeholder="Cari kos atau kota..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-sm">
                    <thead>
                        <tr>
                            <th>Nama kos</th>
                            <th>Kota</th>
                            <th class="mid">Diajukan</th>
                            <th class="mid">Diputuskan</th>
                            <th class="mid">Status</th>
                            <th>Catatan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in baris" :key="item.id">
                            <td><Potong :teks="item.kos_name" :maks="24" /></td>
                            <td><Potong :teks="item.city" :maks="18" /></td>
                            <td class="mid">{{ tanggal(item.created_at) }}</td>
                            <td class="mid">{{ tanggal(item.reviewed_at) || '-' }}</td>
                            <td class="mid"><StatusBadge :status="item.status" /></td>
                            <td>
                                <template v-if="item.review_note"><Potong :teks="item.review_note" :maks="30" /></template>
                                <span v-else class="kosong">-</span>
                            </td>
                            <td>
                                <Link :href="`/appeals/${item.id}`" class="icon-action" title="Lihat detail" :aria-label="`Lihat detail pengajuan ${item.kos_name}`">
                                    <Eye class="size-4" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td colspan="7" class="text-muted-foreground"><DataKosong :ikon="History">Belum ada pengajuan.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
        </section>
    </main>
</template>
