<script setup lang="ts">
import { BellOff } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Flash from '@/components/kosku/Flash.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import NotifAvatar from '@/components/NotifAvatar.vue';
import NotifText from '@/components/NotifText.vue';
import { unread as lencana } from '@/lib/unread';
import { sessionApi as api } from '@/services/sessionApi';

type Notification = {
    id: number;
    kos_id: number | null;
    type: string;
    title: string;
    body: string;
    link: string;
    qty: number;
    is_read: boolean;
    created_at: string;
    actor: { name: string; avatar_url: string | null } | null;
};

const items = ref<Notification[]>([]);
const unread = ref(0);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');

function toDate(value: string) {
    return new Date(`${value.replace(' ', 'T')}Z`);
}

function daysAgo(date: Date) {
    const today = new Date().setHours(0, 0, 0, 0);
    const day = new Date(date).setHours(0, 0, 0, 0);
    return Math.round((today - day) / 86400000);
}

function groupLabel(value: string) {
    const date = toDate(value);
    const days = daysAgo(date);
    if (days <= 0) return 'Hari ini';
    if (days === 1) return 'Kemarin';
    if (days <= 7) return '7 hari terakhir';
    if (days <= 30) return '30 hari terakhir';
    return date.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
}

function timeText(value: string) {
    const date = toDate(value);
    const days = daysAgo(date);
    const clock = date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    if (days === 1) return clock;
    if (days > 1) {
        const day = date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
        return `${day}, ${clock}`;
    }
    const minutes = Math.floor(Math.max(0, Date.now() - date.getTime()) / 60000);
    if (minutes < 1) return 'Baru saja';
    if (minutes < 60) return `${minutes} menit lalu`;
    return `${Math.floor(minutes / 60)} jam lalu`;
}

const groups = computed(() => {
    const result = new Map<string, Notification[]>();
    for (const notification of items.value) {
        const label = groupLabel(notification.created_at);
        result.set(label, [...(result.get(label) ?? []), notification]);
    }
    return [...result].map(([label, list]) => ({ label, list }));
});

async function loadPage(reset = false) {
    if (loading.value) return;
    loading.value = true;
    error.value = '';
    try {
        const cursor = reset ? null : items.value.at(-1);
        const params = new URLSearchParams({ limit: '10' });
        if (cursor) {
            params.set('before_created_at', cursor.created_at);
            params.set('before_id', String(cursor.id));
        }
        const result = await api.get(`/me/notifications?${params.toString()}`);
        items.value = reset ? result.items : [...items.value, ...result.items];
        unread.value = result.unread;
        hasMore.value = result.has_more;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Notifikasi gagal dimuat.';
    } finally {
        loading.value = false;
    }
}

async function markRead(notification: Notification) {
    if (notification.is_read) return;
    error.value = '';
    try {
        await api.post(`/me/notifications/${notification.id}/read`);
        notification.is_read = true;
        unread.value = Math.max(0, unread.value - notification.qty);
        router.reload({ only: ['notificationUnread'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Notifikasi gagal ditandai dibaca.';
        throw exception;
    }
}

async function openNotification(notification: Notification) {
    try {
        await markRead(notification);
        if (notification.link) router.visit(notification.link);
    } catch {
        return;
    }
}

async function markAllRead() {
    error.value = '';
    try {
        await api.post('/me/notifications-read-all');
        items.value.forEach((notification) => {
            notification.is_read = true;
        });
        unread.value = 0;
        lencana.value = 0;
        router.reload({ only: ['notificationUnread'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Notifikasi gagal ditandai dibaca.';
    }
}

onMounted(() => loadPage(true));
</script>

<template>
    <Head title="Notifikasi" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm text-muted-foreground">
                    {{ unread }} belum dibaca
                </p>
            </div>
            <button
                type="button"
                class="min-h-9 rounded-full border bg-card px-4 text-sm font-medium disabled:opacity-50"
                :disabled="!unread"
                @click="markAllRead"
            >
                Baca semua
            </button>
        </header>

        <Flash v-model="error" tone="bad" />

        <section class="space-y-5">
            <div v-for="group in groups" :key="group.label" class="space-y-2">
                <h2 class="text-sm font-semibold">{{ group.label }}</h2>
                <button
                    v-for="notification in group.list"
                    :key="notification.id"
                    type="button"
                    class="flex w-full items-start gap-3 rounded-xl border p-4 text-left"
                    :class="notification.is_read ? 'bg-card hover:border-foreground/30' : 'border-blue-200 bg-blue-50 hover:border-blue-400 dark:border-blue-900 dark:bg-blue-950/50'"
                    @click="openNotification(notification)"
                >
                    <NotifAvatar :type="notification.type" :actor="notification.actor" />
                    <span class="grid min-w-0 flex-1 gap-1">
                        <NotifText :item="notification" />
                        <small class="text-xs text-muted-foreground">
                            {{ timeText(notification.created_at) }}
                            <template v-if="notification.qty > 1">
                                · {{ notification.qty }} kejadian
                            </template>
                        </small>
                    </span>
                    <span
                        v-if="!notification.is_read"
                        class="mt-1.5 size-2 shrink-0 rounded-full bg-blue-600"
                        aria-label="Belum dibaca"
                    />
                </button>
            </div>

            <div
                v-if="items.length === 0 && !loading"
                class="p-8 text-center text-sm text-muted-foreground"
            ><DataKosong :ikon="BellOff">Belum ada notifikasi.</DataKosong></div>
            <button
                v-if="hasMore"
                type="button"
                :disabled="loading"
                class="mx-auto block min-h-9 rounded-full border px-4 text-sm disabled:opacity-50"
                @click="loadPage()"
            >
                {{ loading ? 'Memuat…' : 'Muat 10 notifikasi lagi' }}
            </button>
            <p
                v-if="loading && items.length === 0"
                class="p-8 text-center text-sm text-muted-foreground"
            >
                Memuat notifikasi…
            </p>
        </section>
    </main>
</template>

