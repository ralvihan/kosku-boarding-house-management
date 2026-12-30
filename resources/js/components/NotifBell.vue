<script setup lang="ts">
import { BellOff } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import { Link, router } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { ref } from 'vue';
import NotifAvatar from '@/components/NotifAvatar.vue';
import NotifText from '@/components/NotifText.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { unread } from '@/lib/unread';
import { relatif } from '@/lib/waktu';
import { sessionApi as api } from '@/services/sessionApi';

type Item = { id: number; title: string; body: string; link: string; is_read: boolean; created_at: string; type: string; actor: { name: string; avatar_url: string | null } | null };
const items = ref<Item[]>([]);
const loading = ref(false);
const error = ref('');

async function run(task: () => Promise<void>) {
    error.value = '';
    try {
        await task();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Notifikasi gagal dimuat.';
    }
}

const segarkan = () => router.reload({ only: ['notificationUnread', 'kosUnread', 'navUnread'] });

async function load(open: boolean) {
    if (!open) return;
    loading.value = true;
    await run(async () => {
        const result = await api.get('/me/notifications?limit=5');
        items.value = result.items;
        unread.value = result.unread;
    });
    loading.value = false;
}

const buka = (item: Item) =>
    run(async () => {
        if (!item.is_read) await api.post(`/me/notifications/${item.id}/read`);
        if (item.link) router.visit(item.link);
        else segarkan();
    });

const bacaSemua = () =>
    run(async () => {
        await api.post('/me/notifications-read-all');
        items.value.forEach((item) => (item.is_read = true));
        unread.value = 0;
        segarkan();
    });
</script>

<template>
    <DropdownMenu @update:open="load">
        <DropdownMenuTrigger class="relative rounded-full border p-2 hover:bg-muted" :aria-label="`Notifikasi, ${unread} belum dibaca`">
            <Bell class="size-5" />
            <span v-if="unread > 0" class="absolute -top-1 -right-1 min-w-5 rounded-full bg-destructive px-1 text-center text-xs leading-5 font-semibold text-white">{{ unread > 99 ? '99+' : unread }}</span>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-[min(360px,calc(100vw-24px))] rounded-2xl p-2">
            <div class="flex items-center justify-between px-2 py-1">
                <strong class="text-sm">Notifikasi</strong>
                <button type="button" class="text-xs font-medium text-foreground disabled:opacity-50" :disabled="!unread" @click="bacaSemua">Baca semua</button>
            </div>
            <p v-if="error" class="p-3 text-sm text-destructive" role="alert">{{ error }}</p>
            <div v-else-if="!items.length" class="p-4 text-center text-sm text-muted-foreground"><DataKosong :ikon="BellOff">{{ loading ? 'Memuat…' : 'Belum ada notifikasi.' }}</DataKosong></div>
            <DropdownMenuItem v-for="item in items" :key="item.id" class="mb-1 flex cursor-pointer items-start gap-3 rounded-xl p-3" :class="item.is_read ? '' : 'bg-blue-50 focus:bg-blue-100 dark:bg-blue-950/50 dark:focus:bg-blue-900/60'" @select="buka(item)">
                <NotifAvatar :type="item.type" :actor="item.actor" />
                <span class="grid min-w-0 flex-1 gap-0.5">
                    <NotifText :item="item" />
                    <small class="text-xs text-muted-foreground">{{ relatif(item.created_at) }}</small>
                </span>
                <span v-if="!item.is_read" class="mt-1.5 size-2 shrink-0 rounded-full bg-blue-600" aria-label="Belum dibaca" />
            </DropdownMenuItem>
            <DropdownMenuItem as-child>
                <Link href="/notifications" class="w-full cursor-pointer justify-center rounded-xl py-2 text-sm font-semibold text-foreground">Lihat semua</Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>

