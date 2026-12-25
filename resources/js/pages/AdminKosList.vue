<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Input } from '@/components/ui/input';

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
    status: 'draft' | 'pending' | 'verified' | 'suspended' | 'rejected';
    is_listed: boolean;
    is_featured: boolean;
    contact_name: string;
    contact_email: string;
    created_at: string;
};

const props = defineProps<{ kosList: PlatformKos[] }>();
const search = ref('');
const statusFilter = ref('');
const page = ref(1);
const pageSize = 10;

const statusOptions = [
    { value: 'draft', label: 'Draft' },
    { value: 'pending', label: 'Menunggu' },
    { value: 'verified', label: 'Terverifikasi' },
    { value: 'suspended', label: 'Ditangguhkan' },
    { value: 'rejected', label: 'Ditolak' },
];

const filteredKos = computed(() => {
    const query = search.value.trim().toLocaleLowerCase();

    return props.kosList.filter((kos) => {
        const statusMatches =
            !statusFilter.value || kos.status === statusFilter.value;
        const searchMatches =
            !query ||
            [
                kos.name,
                kos.address,
                kos.district,
                kos.city,
                kos.contact_name,
                kos.contact_email,
                kos.contact_phone,
            ]
                .filter(Boolean)
                .some((value) =>
                    String(value).toLocaleLowerCase().includes(query),
                );

        return statusMatches && searchMatches;
    });
});

const pageCount = computed(() =>
    Math.max(1, Math.ceil(filteredKos.value.length / pageSize)),
);
const visibleKos = computed(() =>
    filteredKos.value.slice((page.value - 1) * pageSize, page.value * pageSize),
);

watch([search, statusFilter], () => {
    page.value = 1;
});

watch(pageCount, (count) => {
    if (page.value > count) page.value = count;
});

function statusLabel(status: PlatformKos['status']) {
    return (
        statusOptions.find((option) => option.value === status)?.label ?? status
    );
}

function dateLabel(value: string) {
    return value.slice(0, 10);
}
</script>

<template>
    <Head title="Semua kos" />

    <main class="mx-auto w-full max-w-7xl space-y-5 p-4 md:p-8">
        <header class="space-y-3">
            <div class="flex flex-wrap gap-4">
                <Link href="/dashboard" class="text-sm underline">
                    Kembali ke dashboard
                </Link>
                <Link href="/admin/kos-requests" class="text-sm underline">
                    Pengajuan kos
                </Link>
                <Link href="/admin/promotions" class="text-sm underline">
                    Promosi platform
                </Link>
            </div>
            <div>
                <h1 class="text-2xl font-semibold">Semua kos terdaftar</h1>
                <p class="text-sm text-muted-foreground">
                    Kos pilihan hanya aktif jika pembayaran promosinya disetujui
                    dan belum kedaluwarsa.
                </p>
            </div>
        </header>

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap gap-3">
                <Input
                    v-model="search"
                    type="search"
                    class="max-w-md"
                    placeholder="Cari nama, alamat, kota, atau kontak..."
                />
                <select
                    v-model="statusFilter"
                    aria-label="Filter status kos"
                    class="h-9 rounded-md border bg-background px-3 text-sm"
                >
                    <option value="">Semua status</option>
                    <option
                        v-for="status in statusOptions"
                        :key="status.value"
                        :value="status.value"
                    >
                        {{ status.label }}
                    </option>
                </select>
                <span class="self-center text-sm text-muted-foreground">
                    {{ filteredKos.length }} kos
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1000px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Nama kos</th>
                            <th class="p-2">Alamat</th>
                            <th class="p-2">Pemilik / pemohon</th>
                            <th class="p-2">Kontak</th>
                            <th class="p-2">Status</th>
                            <th class="p-2">Ditampilkan</th>
                            <th class="p-2">Pilihan KosKu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="kos in visibleKos"
                            :key="kos.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-2">
                                <strong>{{ kos.name }}</strong>
                                <p class="text-xs text-muted-foreground">
                                    {{ kos.gender_type }} ·
                                    {{ dateLabel(kos.created_at) }}
                                </p>
                            </td>
                            <td class="p-2">
                                {{ kos.address }}
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        [kos.district, kos.city]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </p>
                            </td>
                            <td class="p-2">
                                {{ kos.contact_name || '—' }}
                                <p
                                    v-if="kos.contact_email"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ kos.contact_email }}
                                </p>
                            </td>
                            <td class="p-2">
                                {{ kos.contact_phone || '—' }}
                                <p
                                    v-if="
                                        kos.latitude !== null &&
                                        kos.longitude !== null
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ kos.latitude }}, {{ kos.longitude }}
                                </p>
                            </td>
                            <td class="p-2">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs"
                                >
                                    {{ statusLabel(kos.status) }}
                                </span>
                            </td>
                            <td class="p-2">
                                {{ kos.is_listed ? 'Ya' : 'Tidak' }}
                            </td>
                            <td class="p-2">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs"
                                    :class="
                                        kos.is_featured
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : ''
                                    "
                                >
                                    {{ kos.is_featured ? 'Aktif' : 'Tidak' }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="visibleKos.length === 0">
                            <td
                                colspan="7"
                                class="p-6 text-center text-muted-foreground"
                            >
                                Tidak ada kos sesuai pencarian atau filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="filteredKos.length > pageSize"
                class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
            >
                <p class="text-sm text-muted-foreground">
                    Menampilkan {{ (page - 1) * pageSize + 1 }}–{{
                        Math.min(page * pageSize, filteredKos.length)
                    }}
                    dari {{ filteredKos.length }}
                </p>
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                        :disabled="page === 1"
                        @click="page--"
                    >
                        Kembali
                    </button>
                    <span class="text-sm text-muted-foreground">
                        Halaman {{ page }} dari {{ pageCount }}
                    </span>
                    <button
                        type="button"
                        class="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                        :disabled="page >= pageCount"
                        @click="page++"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </section>
    </main>
</template>
