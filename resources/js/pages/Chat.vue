<script setup lang="ts">
import { MessagesSquare } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import { keDate } from '@/lib/waktu';
import Flash from '@/components/kosku/Flash.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Message = {
    id: number;
    kos_id: number;
    sender_id: number;
    sender_name: string;
    sender_avatar_url: string | null;
    sender_role: string;
    body: string;
    created_at: string;
};

type ChatRow =
    | { kind: 'day'; key: string; label: string }
    | { kind: 'message'; key: number; message: Message; mine: boolean };

const props = defineProps<{
    kosId: number;
    kosName: string;
    userId: number;
    messages: Message[];
}>();

const messages = ref([...props.messages]);
const text = ref('');
const error = ref('');
const sending = ref(false);
const loadingOlder = ref(false);
const hasMore = ref(props.messages.length === 50);
const box = ref<HTMLElement | null>(null);
let pollTimer: ReturnType<typeof setInterval> | undefined;
let polling = false;

const rows = computed<ChatRow[]>(() => {
    const output: ChatRow[] = [];
    let currentDay = '';
    for (const message of messages.value) {
        const day = keDate(message.created_at).toLocaleDateString('id-ID', { dateStyle: 'full' });
        if (day !== currentDay) {
            currentDay = day;
            output.push({ kind: 'day', key: `day-${message.id}`, label: day });
        }
        output.push({
            kind: 'message',
            key: message.id,
            message,
            mine: message.sender_id === props.userId,
        });
    }

    return output;
});

function nearBottom() {
    const element = box.value;
    return (
        !element ||
        element.scrollHeight - element.scrollTop - element.clientHeight < 120
    );
}

async function scrollToBottom() {
    await nextTick();
    if (box.value) box.value.scrollTop = box.value.scrollHeight;
}

function append(message: Message) {
    if (messages.value.some((current) => current.id === message.id))
        return false;
    messages.value.push(message);
    return true;
}

async function markRead() {
    await api.post(`/kos/${props.kosId}/chat/read`);
    router.reload({ only: ['notificationUnread'] });
}

async function poll() {
    if (polling) return;
    polling = true;
    try {
        const cursor = messages.value[messages.value.length - 1]?.id;
        const path = cursor
            ? `/kos/${props.kosId}/chat?after_id=${cursor}&limit=100`
            : `/kos/${props.kosId}/chat?limit=50`;
        const incoming: Message[] = await api.get(path);
        const shouldStick = nearBottom();
        let receivedUnread = false;
        for (const message of incoming) {
            if (append(message) && message.sender_id !== props.userId) {
                receivedUnread = true;
            }
            if (!cursor && incoming.length === 50) hasMore.value = true;
        }
        if (incoming.length > 0 && shouldStick) await scrollToBottom();
        if (receivedUnread && document.visibilityState === 'visible') {
            await markRead();
        }
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Obrolan tidak dapat diperbarui. Silakan coba kembali.';
    } finally {
        polling = false;
    }
}

async function loadOlder() {
    if (loadingOlder.value || messages.value.length === 0) return;
    loadingOlder.value = true;
    const element = box.value;
    const previousHeight = element?.scrollHeight ?? 0;
    try {
        const firstMessageId = messages.value[0].id;
        const earlier: Message[] = await api.get(
            `/kos/${props.kosId}/chat?before_id=${firstMessageId}&limit=50`,
        );
        messages.value = [...earlier, ...messages.value];
        hasMore.value = earlier.length === 50;
        await nextTick();
        if (element) element.scrollTop = element.scrollHeight - previousHeight;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Riwayat obrolan tidak dapat dimuat. Silakan coba kembali.';
    } finally {
        loadingOlder.value = false;
    }
}

async function send() {
    const body = text.value.trim();
    if (!body || sending.value) return;
    sending.value = true;
    error.value = '';
    try {
        const message: Message = await api.post(`/kos/${props.kosId}/chat`, {
            body,
        });
        text.value = '';
        append(message);
        await scrollToBottom();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pesan tidak dapat dikirim. Silakan coba kembali.';
    } finally {
        sending.value = false;
    }
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        void send();
    }
}

function onVisibilityChange() {
    if (document.visibilityState === 'visible') {
        void markRead().catch((exception: unknown) => {
            error.value =
                exception instanceof Error
                    ? exception.message
                    : 'Notifikasi obrolan tidak dapat diperbarui. Silakan coba kembali.';
        });
    }
}

onMounted(async () => {
    await scrollToBottom();
    try {
        await markRead();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Notifikasi obrolan tidak dapat diperbarui. Silakan coba kembali.';
    }
    document.addEventListener('visibilitychange', onVisibilityChange);
    pollTimer = setInterval(() => void poll(), 4000);
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
    document.removeEventListener('visibilitychange', onVisibilityChange);
});
</script>

<template>
    <Head :title="`Obrolan - ${kosName}`" />

    <main
        class="mx-auto flex h-[calc(100dvh-10rem)] w-full max-w-none flex-col gap-4 p-4 md:p-8"
    >

        <Flash v-model="error" tone="bad" />

        <section
            class="flex min-h-0 flex-1 flex-col rounded-xl border bg-card p-3 md:p-5"
        >
            <div
                ref="box"
                class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto p-2"
            >
                <button
                    v-if="hasMore"
                    type="button"
                    :disabled="loadingOlder"
                    class="mx-auto mb-2 rounded-full border px-4 py-2 text-sm disabled:opacity-50"
                    @click="loadOlder"
                >
                    {{ loadingOlder ? 'Memuat…' : 'Muat pesan sebelumnya' }}
                </button>
                <div
                    v-if="messages.length === 0"
                    class="m-auto text-center text-sm text-muted-foreground"
                ><DataKosong :ikon="MessagesSquare">Belum ada obrolan. Sapa dulu yuk!</DataKosong></div>
                <template v-for="row in rows" :key="row.key">
                    <div v-if="row.kind === 'day'" class="my-2 text-center">
                        <span
                            class="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground"
                        >
                            {{ row.label }}
                        </span>
                    </div>
                    <div
                        v-else
                        class="flex"
                        :class="row.mine ? 'justify-end' : 'justify-start'"
                    >
                        <article
                            class="max-w-[85%] rounded-2xl px-4 py-2 break-words whitespace-pre-wrap md:max-w-[75%]"
                            :class="
                                row.mine
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted'
                            "
                        >
                            <p
                                v-if="!row.mine"
                                class="mb-1 text-xs font-semibold"
                            >
                                {{ row.message.sender_name }}
                                <span
                                    v-if="row.message.sender_role"
                                    class="font-normal opacity-70"
                                >
                                    · {{ { owner: 'Pemilik', manager: 'Pengelola', resident: 'Penghuni' }[row.message.sender_role] ?? row.message.sender_role }}
                                </span>
                            </p>
                            <p class="text-sm">{{ row.message.body }}</p>
                            <time
                                class="mt-1 block text-right text-[11px] opacity-70"
                            >
                                {{
                                    keDate(row.message.created_at).toLocaleTimeString('id-ID', {
                                        hour: '2-digit',
                                        minute: '2-digit',
                                    })
                                }}
                            </time>
                        </article>
                    </div>
                </template>
            </div>

            <form
                class="mt-3 flex items-end gap-2 border-t pt-3"
                @submit.prevent="send"
            >
                <textarea
                    v-model="text"
                    rows="1"
                    maxlength="2000"
                    aria-label="Pesan"
                    placeholder="Tulis pesan…"
                    class="block max-h-36 min-h-11! min-w-0 flex-1 resize-none field-sizing-content rounded-lg! py-[11px]! text-sm leading-5"
                    @keydown="onKeydown"
                />
                <button
                    type="submit"
                    :disabled="sending || !text.trim()"
                    class="min-h-11 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    {{ sending ? 'Mengirim…' : 'Kirim' }}
                </button>
            </form>
        </section>
    </main>
</template>
