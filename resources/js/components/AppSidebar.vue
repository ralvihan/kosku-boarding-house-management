<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, BookOpen, FolderGit2, LayoutGrid, Shield } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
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
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { sessionApi as api } from '@/services/sessionApi';
import type { NavItem } from '@/types';

const page = usePage();
const unread = ref(Number(page.props.notificationUnread ?? 0));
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
        unread.value = Number(result.unread);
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
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: unread.value ? `Notifikasi (${unread.value})` : 'Notifikasi',
        href: '/notifications',
        icon: Bell,
    },
    ...(isPlatformAdmin.value
        ? [
              {
                  title: pendingAdminActions.value
                      ? `Admin platform (${pendingAdminActions.value})`
                      : 'Admin platform',
                  href: '/admin/kos-requests',
                  icon: Shield,
              },
          ]
        : []),
]);

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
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
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
