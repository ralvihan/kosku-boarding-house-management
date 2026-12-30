<script setup lang="ts">
import { BedDouble } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    kosId: number;
    residents: Array<{
        name: string | null;
        room_number: string;
        avatar_url: string | null;
    }>;
}>();
</script>

<template>
    <Head title="Daftar penghuni" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Daftar penghuni</h2>
            <DataTable :items="residents" :search-keys="['room_number', 'name']" search-placeholder="Cari kamar atau nama..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="p-3">Kamar</th>
                            <th class="p-3">Penghuni</th>
                            <th class="mid p-3">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(resident, index) in baris" :key="`${resident.room_number}-${index}`" class="border-t">
                            <td class="p-3 font-medium"><Potong :teks="resident.room_number" :maks="10" /></td>
                            <td class="p-3">
                                <UserIdentity v-if="resident.name" :name="resident.name" :avatar-url="resident.avatar_url ?? ''" />
                                <span v-else class="text-muted-foreground">-</span>
                            </td>
                            <td class="mid p-3">
                                <span class="badge" :class="resident.name ? 'good' : ''">{{ resident.name ? 'Terisi' : 'Kosong' }}</span>
                            </td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td colspan="3" class="p-8 text-center text-muted-foreground"><DataKosong :ikon="BedDouble">Belum ada kamar.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
            <p class="text-xs text-muted-foreground">
                Nama disensor untuk penghuni yang memilih bersembunyi. Kamu bisa mengatur privasimu di menu Penghuni, bagian Privasi.
            </p>
        </section>
    </main>
</template>
