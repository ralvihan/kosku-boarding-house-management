<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Palette, ShieldCheck, UserRound } from '@lucide/vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { logout } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

const sidebarNavItems = [
    {
        title: 'Profil',
        icon: UserRound,
        href: editProfile(),
    },
    {
        title: 'Keamanan',
        icon: ShieldCheck,
        href: editSecurity(),
    },
    {
        title: 'Tampilan',
        icon: Palette,
        href: editAppearance(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <nav data-persist class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-full border bg-card p-1" aria-label="Pengaturan">
            <Link
                v-for="item in sidebarNavItems"
                :key="toUrl(item.href)"
                :href="item.href"
                class="flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-medium"
                :class="isCurrentOrParentUrl(item.href) ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
            >
                <component :is="item.icon" class="size-4" />
                {{ item.title }}
            </Link>
            <Link
                :href="logout()"
                as="button"
                class="flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-medium text-red-600 hover:bg-red-50 dark:hover:bg-red-950"
                @click="router.flushAll()"
            >
                <LogOut class="size-4" />
                Keluar
            </Link>
        </nav>
        <section class="space-y-10">
            <slot />
        </section>
    </div>
</template>
