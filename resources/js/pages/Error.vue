<script setup>
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({ status: { type: Number, required: true }, message: { type: String, default: null } });
const defaults = {
    403: 'Kamu tidak punya akses ke halaman ini.',
    404: 'Halaman tidak ditemukan.',
    429: 'Terlalu banyak permintaan. Coba lagi sebentar.',
    500: 'Terjadi kesalahan pada server.',
    503: 'Layanan sedang tidak tersedia.',
};
</script>

<template>
    <Head :title="String(props.status)" />
    <main class="flex min-h-svh flex-col items-center justify-center gap-4 bg-background p-6 text-center text-foreground">
        <p class="text-6xl font-semibold text-primary">{{ props.status }}</p>
        <p>{{ props.message || defaults[props.status] }}</p>
        <Link href="/dashboard" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Ke Dashboard</Link>
    </main>
</template>
