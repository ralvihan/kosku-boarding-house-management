<script setup lang="ts">
import { tanggal } from '@/lib/waktu';
import DataTable from '@/components/kosku/DataTable.vue';
import KosTable from '@/components/KosTable.vue';
import AdminNav from '@/components/AdminNav.vue';
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';

type PlatformKos = {
    id: number;
    name: string;
    slug: string;
    address: string;
    city: string;
    district: string | null;
    gender_type: string;
    contact_phone: string | null;
    latitude: number | null;
    longitude: number | null;
    status: 'pending' | 'verified' | 'suspended' | 'rejected' | 'inactive' | 'deactivation';
    deactivation_requested_at: string | null;
    is_listed: boolean;
    is_featured: boolean;
    contact_name: string;
    contact_email: string;
    created_at: string;
    contact_avatar_url: string | null;
};

const props = defineProps<{ kosList: PlatformKos[] }>();
const page = usePage();
const riwayat = computed(() => page.url.split(/[?#]/)[0].endsWith('/history'));
const urutan: Record<string, number> = { deactivation: 0, suspended: 1 };
const daftar = computed(() =>
    props.kosList
        .map((k): PlatformKos => (k.deactivation_requested_at ? { ...k, status: 'deactivation' } : k))
        .filter((k) => (riwayat.value ? ['rejected', 'inactive'] : ['deactivation', 'verified', 'suspended']).includes(k.status))
        .sort((a, b) => (urutan[a.status] ?? 2) - (urutan[b.status] ?? 2)),
);

const statusOptions = computed(() =>
    riwayat.value
        ? [{ value: 'rejected', label: 'Ditolak' }, { value: 'inactive', label: 'Dinonaktifkan' }]
        : [{ value: 'deactivation', label: 'Menunggu nonaktif' }, { value: 'verified', label: 'Terverifikasi' }, { value: 'suspended', label: 'Ditangguhkan' }],
);

</script>

<template>
    <Head :title="riwayat ? 'Riwayat kos' : 'Kos terdaftar'" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <header class="space-y-3">
            <AdminNav />
        </header>

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">{{ riwayat ? 'Riwayat kos' : 'Kos terdaftar' }}</h2>
            <DataTable :key="page.url" :items="daftar" :search-keys="['name', 'address', 'district', 'city', 'contact_name', 'contact_email', 'contact_phone']" filter-key="status" :filters="statusOptions" search-placeholder="Cari nama, alamat, kota, atau kontak..." v-slot="{ items: baris }">
                <KosTable :baris="baris" />
            </DataTable>
        </section>
    </main>
</template>
