<script setup lang="ts">
import { Link, usePage, router } from '@inertiajs/vue3';
import { Bell, Building2, CalendarDays, History, LayoutDashboard } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { unread } from '@/lib/unread';
import { sessionApi as api } from '@/services/sessionApi';
import type { NavItem } from '@/types';

const page = usePage();
const { setOpen, isMobile } = useSidebar();

// Desktop: buka saat cursor masuk, tutup saat keluar. Mobile tetap pakai hamburger.
function openOnHover() {
    if (!isMobile.value) setOpen(true);
}

function closeOnLeave(event: MouseEvent) {
    const sidebar = event.currentTarget as HTMLElement;
    // jangan tutup kalau menu akun lagi kebuka
    if (!isMobile.value && !sidebar.querySelector('[aria-expanded="true"]')) {
        setOpen(false);
    }
}
unread.value = Number(page.props.notificationUnread ?? 0);
const pendingAdminActions = ref(0);
let unreadPoll: number | undefined;
let adminPoll: number | undefined;

const isPlatformAdmin = computed(() => Boolean(page.props.isPlatformAdmin));

watch(
    () => page.props.notificationUnread,
    (count) => {
        unread.value = Number(count ?? 0);
    },
);

async function refreshUnread() {
    try {
        const result = await api.get('/me/notifications/unread');
        const jumlah = Number(result.unread);
        if (jumlah === unread.value) return;
        unread.value = jumlah;
        // Segarkan juga angka di sidebar dan menu.
        router.reload({ only: ['kosUnread', 'navUnread', 'notificationUnread'] });
    } catch (error) {
        console.error('Gagal memperbarui jumlah notifikasi.', error);
    }
}

async function refreshAdminActions() {
    if (!isPlatformAdmin.value) return;

    try {
        const result = await api.get('/admin/kos-requests/count');
        pendingAdminActions.value = Number(result.count);
    } catch (error) {
        console.error('Gagal memperbarui jumlah pengajuan admin.', error);
    }
}

onMounted(() => {
    if (!isMobile.value) setOpen(false);
    void refreshUnread();
    unreadPoll = window.setInterval(() => void refreshUnread(), 30000);
    if (isPlatformAdmin.value) {
        void refreshAdminActions();
        adminPoll = window.setInterval(() => void refreshAdminActions(), 30000);
    }
});

onBeforeUnmount(() => {
    if (unreadPoll !== undefined) window.clearInterval(unreadPoll);
    if (adminPoll !== undefined) window.clearInterval(adminPoll);
});

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: Building2,
    },
    {
        title: 'Kalender',
        href: '/calendar',
        icon: CalendarDays,
    },
    {
        title: 'Notifikasi',
        badge: unread.value,
        href: '/notifications',
        icon: Bell,
    },
    ...(!isPlatformAdmin.value
        ? [{ title: 'Riwayat persetujuan', href: '/approval-history', icon: History, badge: Number((page.props.navUnread as any)?.riwayat ?? 0) }]
        : []),
    ...(isPlatformAdmin.value
        ? [
              {
                  title: 'Dashboard Admin',
                  badge: pendingAdminActions.value,
                  href: '/admin/dashboard',
                  icon: LayoutDashboard,
              },
          ]
        : []),
]);
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="sidebar"
        @mouseenter="openOnHover"
        @mouseleave="closeOnLeave"
    >
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>

