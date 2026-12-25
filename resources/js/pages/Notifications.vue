<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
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
};

const items = ref<Notification[]>([]);
const unread = ref(0);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');

const labels: Record<string, string> = {
    chat: 'Obrolan',
    announcement: 'Pengumuman',
    payment: 'Pembayaran',
    request: 'Persetujuan',
    adjustment: 'Keringanan',
};

function relativeTime(value: string) {
    const timestamp = new Date(value.replace(' ', 'T')).getTime();
    const seconds = Math.max(0, Math.floor((Date.now() - timestamp) / 1000));
    if (seconds < 60) return 'Baru saja';
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes} menit lalu`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    return new Date(timestamp).toLocaleDateString('id-ID');
}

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
        router.reload({ only: ['notificationUnread'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Notifikasi gagal ditandai dibaca.';
    }
}

onMounted(async () => {
    await loadPage(true);
    if (unread.value === 0) return;

    try {
        await markAllRead();
    } catch {
        return;
    }
});
</script>

<template>
    <Head title="Notifikasi" />

    <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link href="/dashboard" class="text-sm underline">
                    Dashboard
                </Link>
                <h1 class="mt-2 text-2xl font-semibold">Notifikasi</h1>
                <p class="text-sm text-muted-foreground">
                    {{ unread }} belum dibaca
                </p>
            </div>
            <button
                v-if="unread > 0"
                type="button"
                class="min-h-9 rounded-full border px-4 text-sm"
                @click="markAllRead"
            >
                Tandai semua dibaca
            </button>
        </header>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <section class="space-y-2 rounded-xl border bg-card p-4 md:p-5">
            <button
                v-for="notification in items"
                :key="notification.id"
                type="button"
                class="flex w-full items-start gap-3 rounded-lg p-3 text-left hover:bg-muted/60"
                :class="notification.is_read ? '' : 'bg-primary/5'"
                @click="openNotification(notification)"
            >
                <span
                    class="w-24 shrink-0 pt-0.5 text-xs font-semibold text-primary"
                >
                    {{ labels[notification.type] ?? 'Aktivitas' }}
                </span>
                <span class="grid min-w-0 flex-1 gap-1">
                    <strong class="text-sm">{{ notification.title }}</strong>
                    <span class="truncate text-sm text-muted-foreground">
                        {{ notification.body }}
                    </span>
                    <small class="text-xs text-muted-foreground">
                        {{ relativeTime(notification.created_at) }}
                        <template v-if="notification.qty > 1">
                            · {{ notification.qty }} kejadian
                        </template>
                    </small>
                </span>
                <span
                    v-if="!notification.is_read"
                    class="mt-1.5 size-2 shrink-0 rounded-full bg-destructive"
                    aria-label="Belum dibaca"
                />
            </button>

            <p
                v-if="items.length === 0 && !loading"
                class="p-8 text-center text-sm text-muted-foreground"
            >
                Belum ada notifikasi.
            </p>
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
