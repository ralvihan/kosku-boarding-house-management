<script setup lang="ts">
import { Scale } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { Link } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { sessionApi } from '@/services/sessionApi.js';
import { tanggal } from '@/lib/waktu';

type Appeal = { id: number; kos_name: string; applicant: string; applicant_avatar_url: string | null; created_at: string; type: 'registration' | 'suspension'; open: boolean; accepted: boolean; closed: boolean; waiting: boolean };

const appeals = ref<Appeal[]>([]);
const state = (a: Appeal): [string, string] => {
    if (a.accepted) return ['Diterima', 'good'];
    if (a.closed) return ['Ditolak', 'bad'];
    if (!a.open) return ['Selesai', 'off'];
    return a.waiting ? ['Perlu dibalas', 'warn'] : ['Menunggu pemohon', ''];
};

onMounted(async () => {
    appeals.value = await sessionApi.get('/admin/appeals');
});
</script>

<template>
    <section class="space-y-3 rounded-xl border bg-card p-5">
        <h2 class="font-semibold">Banding masuk</h2>
        <DataTable :items="appeals" :search-keys="['kos_name', 'applicant']" search-placeholder="Cari kos atau pemohon..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
            <table class="w-full min-w-[700px] text-sm">
                <thead>
                    <tr>
                        <th>Nama kos</th>
                        <th>Pemohon</th>
                        <th>Jenis</th>
                        <th class="mid">Diajukan</th>
                        <th class="mid">Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="appeal in baris" :key="appeal.id">
                        <td><Potong :teks="appeal.kos_name" :maks="24" /></td>
                        <td><UserIdentity :name="appeal.applicant" :avatar-url="appeal.applicant_avatar_url ?? ''" /></td>
                        <td>{{ appeal.type === 'suspension' ? 'Kos ditangguhkan' : 'Pengajuan ditolak' }}</td>
                        <td class="mid">{{ tanggal(appeal.created_at) }}</td>
                        <td class="mid"><span class="badge" :class="state(appeal)[1]">{{ state(appeal)[0] }}</span></td>
                        <td>
                            <Link :href="`/admin/appeals/${appeal.id}`" class="icon-action" title="Lihat detail" :aria-label="`Lihat detail banding ${appeal.kos_name}`">
                                <Eye class="size-4" />
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="!baris.length">
                        <td colspan="6" class="text-muted-foreground"><DataKosong :ikon="Scale">Belum ada banding.</DataKosong></td>
                    </tr>
                </tbody>
            </table>
        </div>
</DataTable>
    </section>
</template>
