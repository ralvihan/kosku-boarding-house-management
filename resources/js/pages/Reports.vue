<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye, MessageSquareWarning } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { jam, tanggal } from '@/lib/waktu';

defineProps<{
    kosId: number;
    role: string;
    reports: Array<{ id: number; title: string; status: string; reporter: string; avatar_url: string; created_at: string; balasan: number }>;
}>();
const label: Record<string, string> = { baru: 'Belum ditanggapi', diproses: 'Diproses', selesai: 'Selesai' };
const nada: Record<string, string> = { baru: 'bad', diproses: 'warn', selesai: 'good' };
const filters = Object.entries(label).map(([value, teks]) => ({ value, label: teks }));
</script>

<template>
    <Head title="Aduan" />
    <main class="mx-auto w-full max-w-none space-y-4 p-4 md:p-8">
        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Aduan</h2>
                <Link v-if="role === 'resident'" :href="`/properties/${kosId}/reports/create`" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Buat aduan</Link>
            </div>
            <DataTable v-if="reports.length" :items="reports" :search-keys="['title', 'reporter']" search-placeholder="Cari judul atau pengadu..." filter-key="status" :filters="filters" :priority-values="['baru', 'diproses']" v-slot="{ items }">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-muted/50">
                            <tr><th class="p-3">Judul</th><th class="p-3">Pengadu</th><th class="mid p-3">Tanggal</th><th class="mid p-3">Balasan</th><th class="mid p-3">Status</th><th class="p-3">Aksi</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in items" :key="r.id" class="border-t">
                                <td class="p-3"><Potong :teks="r.title" :maks="40" /></td>
                                <td class="p-3 whitespace-nowrap"><UserIdentity :name="r.reporter" :avatar-url="r.avatar_url" /></td>
                                <td class="mid p-3 whitespace-nowrap">{{ tanggal(r.created_at) }}, {{ jam(r.created_at) }}</td>
                                <td class="mid p-3">{{ r.balasan }}</td>
                                <td class="mid p-3"><span class="badge whitespace-nowrap" :class="nada[r.status]">{{ label[r.status] }}</span></td>
                                <td class="p-3"><Link :href="`/properties/${kosId}/reports/${r.id}`" class="icon-action" title="Lihat dan balas" aria-label="Lihat dan balas"><Eye class="size-4" /></Link></td>
                            </tr>
                            <tr v-if="!items.length"><td colspan="6" class="p-3 text-center text-muted-foreground">Tidak ada aduan yang cocok.</td></tr>
                        </tbody>
                    </table>
                </div>
            </DataTable>
            <div v-else class="py-6 text-center text-sm text-muted-foreground"><DataKosong :ikon="MessageSquareWarning">Belum ada aduan.</DataKosong></div>
        </section>
    </main>
</template>
