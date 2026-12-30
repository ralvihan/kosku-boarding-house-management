<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { sessionApi as api } from '@/services/sessionApi';

const page = usePage();
const tabs = [
    { href: '/admin/dashboard', label: 'Dashboard Admin' },
    { href: '/admin/property-applications', label: 'Pengajuan kos' },
    { href: '/admin/appeals', label: 'Banding' },
    { href: '/admin/promotions', label: 'Promosi platform' },
    {
        href: '/admin/properties',
        label: 'Kelola kos',
        items: [
            { href: '/admin/properties', label: 'Kos terdaftar' },
            { href: '/admin/properties/history', label: 'Riwayat kos' },
        ],
    },
];
const path = computed(() => page.url.split(/[?#]/)[0]);

// Angka menunggu per menu. Sumbernya sama dengan badge Dashboard Admin di sidebar.
const pending = ref({ kos: 0, promosi: 0, banding: 0, nonaktif: 0 });
const count = (href: string) =>
    ({
        '/admin/property-applications': pending.value.kos,
        '/admin/appeals': pending.value.banding,
        '/admin/promotions': pending.value.promosi,
        '/admin/properties': pending.value.nonaktif,
    })[href] ?? 0;
const total = (tab: { href: string; items?: { href: string }[] }) =>
    (tab.items ?? [tab]).reduce((sum, item) => sum + count(item.href), 0);
const badge = 'min-w-5 rounded-full bg-destructive px-1 text-center text-xs font-semibold leading-5 text-white';

watch(
    () => page.url,
    async () => {
        try {
            pending.value = await api.get('/admin/kos-requests/count');
        } catch (error) {
            console.error('Gagal memuat jumlah menu admin.', error);
        }
    },
    { immediate: true },
);
const pill = (href: string) => [
    'flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium whitespace-nowrap',
    path.value === href || path.value.startsWith(`${href}/`) ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
];
</script>

<template>
    <div class="mb-5" data-persist>
        <nav class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-full border bg-card p-1">
            <template v-for="tab in tabs" :key="tab.href">
                <DropdownMenu v-if="tab.items">
                    <DropdownMenuTrigger :class="pill(tab.href)">
                        {{ tab.label }}
                        <span v-if="total(tab)" :class="badge">{{ total(tab) }}</span>
                        <ChevronDown class="chev size-4" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" class="min-w-44 rounded-2xl p-1">
                        <DropdownMenuItem v-for="item in tab.items" :key="item.href" as-child :class="item.href === path ? 'bg-primary font-semibold text-primary-foreground focus:bg-primary focus:text-primary-foreground' : ''">
                            <Link :href="item.href" class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-2">
                                {{ item.label }}
                                <span v-if="count(item.href)" :class="[badge, 'ml-auto']">{{ count(item.href) }}</span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Link v-else :href="tab.href" :class="pill(tab.href)">
                    {{ tab.label }}
                    <span v-if="count(tab.href)" :class="badge">{{ count(tab.href) }}</span>
                </Link>
            </template>
        </nav>
    </div>
</template>
