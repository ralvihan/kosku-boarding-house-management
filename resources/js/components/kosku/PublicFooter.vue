<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const legal = [
    { href: '/privacy', label: 'Kebijakan Privasi' },
    { href: '/terms', label: 'Syarat dan Ketentuan' },
    { href: '/cookies', label: 'Kebijakan Cookie' },
];
</script>

<template>
    <footer class="mt-12 pb-6">
        <div class="flex flex-wrap items-center justify-between gap-4 pb-5">
            <Link href="/" class="flex items-center gap-2 text-xl font-bold">
                <AppLogoIcon class="size-7 text-[#e9764c]" /> KosKu
            </Link>
            <nav aria-label="Navigasi bawah" class="flex gap-6 text-sm font-semibold">
                <Link href="/">Beranda</Link>
                <Link href="/search">Cari kos</Link>
                <Link href="/faq">FAQ</Link>
            </nav>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-current/15 pt-5 text-sm">
            <span class="opacity-70">© {{ new Date().getFullYear() }} KosKu</span>
            <nav aria-label="Dokumen hukum" class="flex flex-wrap gap-x-6 gap-y-2">
                <Link v-for="item in legal" :key="item.href" :href="item.href" class="opacity-70 hover:opacity-100">{{ item.label }}</Link>
            </nav>
        </div>
    </footer>
</template>

