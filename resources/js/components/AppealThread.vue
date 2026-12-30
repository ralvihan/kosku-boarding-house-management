<script setup lang="ts">
import { MessagesSquare } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Flash from '@/components/kosku/Flash.vue';
import { BellRing } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { sessionApi } from '@/services/sessionApi.js';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { jam, tanggal } from '@/lib/waktu';

const props = defineProps<{ requestId: number }>();
const emit = defineEmits<{ approved: [] }>();

type Thread = {
    messages: Array<{ id: number; body: string; is_admin: boolean; kind: string; sender: string; created_at: string }>;
    is_admin: boolean;
    can_reply: boolean;
    can_remind: boolean;
    can_approve: boolean;
    closed: boolean;
    closed_note: string | null;
    closed_at: string | null;
};

const thread = ref<Thread | null>(null);
const body = ref('');
const error = ref('');
const busy = ref(false);
const notice = ref('');
const rejecting = ref(false);
const note = ref('');
let timer: number | undefined;
const list = ref<HTMLElement | null>(null);

function send() {
    if (body.value.trim() && !busy.value) void run('', { body: body.value });
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

const mine = (message: Thread['messages'][number]) => message.is_admin === thread.value?.is_admin;
const waiting = computed(() => {
    const t = thread.value;
    return !!t && !t.can_reply && !t.closed && !t.is_admin && t.messages.length > 0;
});
const subtitle = computed(() => {
    const t = thread.value;
    if (!t || !t.messages.length || t.closed) return '';
    if (waiting.value) return 'Menunggu balasan admin';
    const last = t.messages[t.messages.length - 1];
    return t.can_approve && mine(last) ? 'Menunggu balasan pemohon' : '';
});

// Gulir ke pesan terbaru hanya saat ada pesan baru, bukan di setiap muat ulang.
watch(
    () => thread.value?.messages.length,
    async () => {
        await nextTick();
        if (list.value) list.value.scrollTop = list.value.scrollHeight;
    },
);

async function load() {
    try {
        thread.value = await sessionApi.get(`/appeals/${props.requestId}`);
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Data banding tidak dapat dimuat. Silakan coba kembali.';
    }
}

async function run(path: string, payload = {}) {
    busy.value = true;
    error.value = '';
    try {
        await sessionApi.post(`/appeals/${props.requestId}${path}`, payload);
        body.value = '';
        await load();
        if (path === '/approve' || path === '/reject') {
            rejecting.value = false;
            emit('approved');
        }
        if (path === '/remind') notice.value = 'Pengingat berhasil dikirim kepada admin.';
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Pesan tidak dapat dikirim. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    void load();
    timer = window.setInterval(load, 15000);
});
onBeforeUnmount(() => window.clearInterval(timer));
</script>

<template>
    <div v-if="thread && !thread.messages.length && !thread.can_reply" class="rounded-2xl border bg-background p-10 text-center text-sm text-muted-foreground"><DataKosong :ikon="MessagesSquare">Tidak ada percakapan.</DataKosong></div>
    <div v-else-if="thread" class="overflow-hidden rounded-2xl border bg-card">
        <header class="border-b px-5 py-3">
            <p class="font-semibold">{{ thread.messages.length ? 'Percakapan banding' : 'Ajukan banding' }}</p>
            <p v-if="subtitle" class="text-xs text-muted-foreground">{{ subtitle }}</p>
        </header>

        <ul v-if="thread.messages.length" ref="list" class="flex max-h-[26rem] flex-col gap-2 overflow-y-auto p-4 md:px-5">
            <li v-for="message in thread.messages" :key="message.id" class="flex" :class="mine(message) ? 'justify-end' : 'justify-start'">
                <article class="max-w-[85%] rounded-2xl px-4 py-2 break-words whitespace-pre-wrap md:max-w-[75%]" :class="mine(message) ? 'bg-primary text-primary-foreground' : 'bg-muted'">
                    <p v-if="!mine(message)" class="mb-1 text-xs font-semibold">{{ message.is_admin ? 'Admin' : message.sender }}</p>
                    <p class="text-sm">{{ message.body }}</p>
                    <time class="mt-1 block text-right text-[11px] opacity-70" :datetime="message.created_at">{{ jam(message.created_at) }}</time>
                </article>
            </li>
        </ul>

        <p v-if="thread.closed" class="err border-t px-5 py-3 text-sm">
            Banding ditolak pada {{ tanggal(thread.closed_at) }}.
            <span v-if="thread.closed_note" class="block">Alasan: {{ thread.closed_note }}</span>
        </p>

        <footer v-if="thread.can_reply || thread.can_approve || waiting" class="space-y-3 border-t p-3 md:px-5">
            <form v-if="thread.can_reply" class="flex items-end gap-2" @submit.prevent="send">
                <textarea
                    v-model="body"
                    rows="1"
                    maxlength="1000"
                    aria-label="Pesan"
                    placeholder="Tulis pesan…"
                    class="block max-h-36 min-h-11! min-w-0 flex-1 resize-none field-sizing-content rounded-lg! py-[11px]! text-sm leading-5"
                    @keydown="onKeydown"
                ></textarea>
                <button type="submit" class="min-h-11 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50" :disabled="busy || !body.trim()">
                    {{ busy ? 'Mengirim…' : 'Kirim' }}
                </button>
            </form>
            <div v-if="thread.can_approve || waiting" class="flex flex-wrap justify-end gap-2">
                <template v-if="thread.can_approve">
                    <button type="button" class="min-h-10 rounded-full border px-5 text-sm disabled:opacity-50" :disabled="busy" @click="rejecting = true">
                        Tolak banding
                    </button>
                    <button type="button" class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50" :disabled="busy" @click="run('/approve')">
                        Terima banding
                    </button>
                </template>
                <button v-if="waiting" type="button" class="inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium disabled:opacity-50" :disabled="busy || !thread.can_remind" @click="run('/remind')">
                    <BellRing class="size-4" />
                    {{ thread.can_remind ? 'Ingatkan admin' : 'Pengingat sudah terkirim' }}
                </button>
            </div>
        </footer>
        <Dialog :open="rejecting" @update:open="(open) => (rejecting = open)">
            <DialogContent :aria-describedby="undefined">
                <DialogTitle>Tolak banding</DialogTitle>
                <p class="text-sm text-muted-foreground">Banding akan ditutup dan tidak dapat dibalas lagi.</p>
                <textarea v-model="note" rows="3" maxlength="255" class="w-full rounded-xl border p-3 text-sm" placeholder="Alasan penolakan (opsional)"></textarea>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full border px-5 py-2 text-sm" @click="rejecting = false">Batal</button>
                    <button type="button" class="rounded-full bg-destructive px-5 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="busy" @click="run('/reject', { note })">Tolak dan selesaikan</button>
                </div>
            </DialogContent>
        </Dialog>
        <Flash v-model="notice" />
        <Flash v-model="error" tone="bad" />
    </div>
</template>
