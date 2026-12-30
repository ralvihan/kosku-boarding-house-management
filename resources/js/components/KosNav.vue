<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { BedDouble, LayoutDashboard, MessagesSquare, ReceiptText, Settings, Users, KeyRound, ChevronDown } from '@lucide/vue';
import type { Component } from 'vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { computed } from 'vue';

const page = usePage();
const kos = computed(() => page.props.currentKos as { id: number; slug: string; name: string; role: 'owner' | 'manager' | 'resident' } | null);

const staff = ['owner', 'manager'];
const all = [...staff, 'resident'];
type Item = { path: string; label: string; roles: string[] };
const groups: Array<{ label: string; icon: Component; items: Item[] }> = [
    { label: 'Dashboard', icon: LayoutDashboard, items: [{ path: 'dashboard', label: 'Dashboard', roles: staff }] },
    { label: 'Dashboard', icon: LayoutDashboard, items: [{ path: 'my-tenancy', label: 'Dashboard', roles: ['resident'] }] },
    {
        label: 'Tagihan saya', icon: ReceiptText, items: [
            { path: 'my-tenancy/bills', label: 'Tagihan', roles: ['resident'] },
            { path: 'my-tenancy/payments', label: 'Riwayat bayar', roles: ['resident'] },
        ],
    },
    { label: 'Pengajuan', icon: KeyRound, items: [{ path: 'my-tenancy/requests', label: 'Pengajuan', roles: ['resident'] }] },
    {
        label: 'Kamar', icon: BedDouble, items: [
            { path: 'rooms', label: 'Kamar', roles: staff },
            { path: 'rooms/types', label: 'Tipe kamar', roles: ['owner'] },
        ],
    },
    {
        label: 'Penghuni', icon: Users, items: [
            { path: 'tenancies', label: 'Daftar penghuni', roles: all },
            { path: 'my-tenancy/privacy', label: 'Privasi', roles: ['resident'] },
            { path: 'approvals', label: 'Persetujuan', roles: staff },
        ],
    },
    {
        label: 'Tagihan', icon: ReceiptText, items: [
            { path: 'billing', label: 'Tagihan', roles: staff },
            { path: 'billing/payments', label: 'Pembayaran masuk', roles: staff },
        ],
    },
    {
        label: 'Komunikasi', icon: MessagesSquare, items: [
            { path: 'chat', label: 'Obrolan', roles: all },
            { path: 'announcements', label: 'Pengumuman', roles: all },
            { path: 'reviews', label: 'Ulasan', roles: all },
            { path: 'reports', label: 'Aduan', roles: all },
        ],
    },
    {
        label: 'Kelola kos', icon: Settings, items: [
            { path: 'settings', label: 'Profil kos', roles: ['owner'] },
            { path: 'members', label: 'Pengelola', roles: ['owner'] },
            { path: 'promotion', label: 'Promosi', roles: ['owner'] },
        ],
    },
];

const counts = computed(() => (page.props.kosUnread ?? {}) as Record<string, number>);
const kunci: Record<string, string> = { reviews: 'ulasan', 'billing/payments': 'billing/pembayaran' };
const count = (path: string) => counts.value[kunci[path] ?? path] ?? 0;
const total = (items: Item[]) => items.reduce((sum, item) => sum + count(item.path), 0);
const show = (n: number) => (n > 99 ? '99+' : n);
const badge = 'min-w-5 rounded-full bg-destructive px-1 text-center text-xs font-semibold leading-5 text-white';

const href = (path: string) => `/properties/${kos.value?.slug}/${path}`;
const path = computed(() => new URL(page.url, window.location.origin).pathname);
const segment = computed(() => path.value.match(/\/properties\/[^/]+\/([^/]+)/)?.[1] ?? '');
const visible = computed(() =>
    groups
        .map((group) => ({ ...group, items: group.items.filter((item) => kos.value && item.roles.includes(kos.value.role)) }))
        .filter((group) => group.items.length),
);
const active = computed(() => visible.value.find((group) => group.items.some((item) => path.value === href(item.path)))
    ?? visible.value.find((group) => group.items.some((item) => item.path.startsWith('my-tenancy/') && path.value.startsWith(`${href(item.path)}/`)))
    ?? visible.value.find((group) => group.items.some((item) => item.path.split('/')[0] === segment.value)));
</script>

<template>
    <div v-if="kos" data-persist class="mx-auto w-full max-w-none space-y-2 px-4 pt-4 md:px-8">
        <p class="text-sm font-semibold">{{ kos.name }}</p>
        <nav class="flex w-fit max-w-full flex-wrap gap-1 rounded-3xl border bg-card p-1" :aria-label="`Menu ${kos.name}`">
            <template v-for="group in visible" :key="group.label">
                <DropdownMenu v-if="group.items.length > 1">
                    <DropdownMenuTrigger
                        class="flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium"
                        :class="active?.label === group.label ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
                    >
                        <component :is="group.icon" class="size-4" />
                        {{ group.label }}
                        <span v-if="total(group.items)" :class="badge">{{ show(total(group.items)) }}</span>
                        <ChevronDown class="chev size-4" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" class="min-w-44 rounded-2xl p-1">
                        <DropdownMenuItem v-for="item in group.items" :key="item.path" as-child :class="href(item.path) === path ? 'bg-primary font-semibold text-primary-foreground focus:bg-primary focus:text-primary-foreground' : ''">
                            <Link :href="href(item.path)" class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-2">
                                {{ item.label }}
                                <span v-if="count(item.path)" :class="[badge, 'ml-auto']">{{ show(count(item.path)) }}</span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Link
                    v-else
                    :href="href(group.items[0].path)"
                    class="flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium"
                    :class="active?.label === group.label ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
                >
                    <component :is="group.icon" class="size-4" />
                    {{ group.label }}
                    <span v-if="total(group.items)" :class="badge">{{ show(total(group.items)) }}</span>
                </Link>
            </template>
        </nav>
    </div>
</template>
