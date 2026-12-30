<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const { isMobile } = useSidebar();
const open = ref(false);
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu v-model:open="open">
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        data-test="sidebar-menu-button"
                    >
                        <UserInfo :user="user" />
                        <component :is="open ? ChevronLeft : ChevronRight" class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="menu-akun w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                    :side="isMobile ? 'top' : 'right'"
                    align="end"
                    :side-offset="isMobile ? 4 : 16"
                >
                    <UserMenuContent :user="user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>

<style>
/* Menu akun di-portal ke body, jadi style-nya sengaja tidak scoped. */
.menu-akun {
    background-color: var(--sidebar);
    background-image: radial-gradient(circle 240px at 100% 100%, rgb(217 98 59 / 0.65), transparent 100%);
    border-color: rgb(255 255 255 / 0.15);
    color: #fff;
}
.menu-akun * { color: inherit !important; }
.menu-akun .text-muted-foreground { opacity: 0.7; }
.menu-akun [data-slot='dropdown-menu-separator'] { background: rgb(255 255 255 / 0.15); }
.menu-akun [data-slot='dropdown-menu-item'][data-highlighted] { background: rgb(255 255 255 / 0.16); }
</style>
