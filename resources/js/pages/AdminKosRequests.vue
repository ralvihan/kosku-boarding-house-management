<script setup lang="ts">
import AdminNav from '@/components/AdminNav.vue';
import KosTable from '@/components/KosTable.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ kosList: any[] }>();
const daftar = computed(() => props.kosList.filter((k) => k.status === 'pending'));
const cities = computed(() => [...new Set(daftar.value.map((k) => k.city))].sort().map((city) => ({ value: city, label: city })));
</script>

<template>
    <Head title="Tinjau pengajuan kos" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <AdminNav />

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Pengajuan kos</h2>
            <DataTable :items="daftar" :search-keys="['name', 'address', 'district', 'city', 'contact_name', 'contact_email', 'contact_phone']" filter-key="city" :filters="cities" search-placeholder="Cari nama, alamat, kota, atau kontak..." v-slot="{ items: baris }">
                <KosTable :baris="baris" />
            </DataTable>
        </section>
    </main>
</template>
