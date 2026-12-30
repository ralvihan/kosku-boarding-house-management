<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import NotifBell from '@/components/NotifBell.vue';

const titles: Record<string, string> = {
    Dashboard: 'Beranda',
    DaftarKos: 'Daftarkan kos',
    Notifications: 'Notifikasi',
    AdminDashboard: 'Dashboard Admin',
    AdminKosRequests: 'Pengajuan kos',
    AdminAppealList: 'Banding',
    AdminKosList: 'Kelola kos',
    AdminKosDetail: 'Detail kos',
    AdminPromotions: 'Promosi platform',
    KosOverview: 'Dashboard',
    Rooms: 'Kamar',
    Tenancies: 'Penghuni',
    Billing: 'Tagihan & pembayaran',
    TenantRequests: 'Persetujuan',
    Announcements: 'Pengumuman',
    Chat: 'Obrolan',
    KosMembers: 'Pengelola',
    KosSettings: 'Pengaturan kos',
    KosPromotion: 'Promosi',
    Residents: 'Penghuni',
    KosUlasan: 'Ulasan',
    AppealDetail: 'Banding',
    ApprovalHistory: 'Riwayat persetujuan',
};

const page = usePage();
const isPublic = computed(() => page.component === 'KosDetail');
const tenancyTitles: Record<string, string> = { bills: 'Tagihan', payments: 'Riwayat bayar', requests: 'Pengajuan', privacy: 'Privasi' };
const title = computed(() => {
    if (page.component.startsWith('settings/')) return 'Pengaturan';
    if (page.component === 'MyTenancy') return tenancyTitles[page.url.match(/\/my-tenancy\/(\w+)/)?.[1] ?? ''] ?? 'Dashboard';
    return titles[page.component] ?? 'KosKu';
});
</script>

<template>
    <header :class="{ 'md:hidden': isPublic }" class="sticky top-0 z-20 h-14 shrink-0 border-b bg-background">
        <div class="mx-auto flex h-full w-full max-w-none items-center gap-2 px-4 md:px-8">
        <SidebarTrigger class="-ml-1 md:hidden" />
        <h1 v-if="!isPublic" class="min-w-0 flex-1 truncate text-xl font-semibold">{{ title }}</h1>
        <NotifBell v-if="!isPublic" />
        </div>
    </header>
</template>
