<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Jejak from '@/components/Jejak.vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { jam, tanggal } from '@/lib/waktu';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps<{
    kosId: number;
    role: string;
    isReporter: boolean;
    replies: Array<{ id: number; body: string; name: string; created_at: string; dari_pengadu: number | boolean }>;
    report: { id: number; title: string; body: string; status: string; reporter: string; created_at: string; updated_at: string | null };
    files: Array<{ id: number; mime: string }>;
}>();
const label: Record<string, string> = { baru: 'Belum ditanggapi', diproses: 'Diproses', selesai: 'Selesai' };
const nada: Record<string, string> = { baru: 'bad', diproses: 'warn', selesai: 'good' };
const reply = ref('');
const busy = ref(false);
const error = ref('');
const url = (id: number) => `/api/kos/${props.kosId}/reports/files/${id}`;

async function kirim(aksi: 'replies' | 'done') {
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/kos/${props.kosId}/reports/${props.report.id}/${aksi}`, aksi === 'replies' ? { body: reply.value } : {});
        reply.value = '';
        menutup.value = false;
        router.reload();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Aduan tidak dapat diperbarui.';
    } finally {
        busy.value = false;
    }
}
const menutup = ref(false);
const list = ref<HTMLElement | null>(null);
const milikSaya = (p: { dari_pengadu: number | boolean }) => Boolean(p.dari_pengadu) === props.isReporter;
const keterangan = computed(() => {
    if (props.report.status === 'selesai' || !props.replies.length) return '';
    const terakhir = props.replies[props.replies.length - 1];
    if (!milikSaya(terakhir)) return '';
    return props.isReporter ? 'Menunggu balasan pengelola' : 'Menunggu balasan pengadu';
});

function send() {
    if (reply.value.trim() && !busy.value) void kirim('replies');
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

// Gulir ke pesan terbaru, dan muat balasan baru tiap 15 detik seperti percakapan banding.
const gulir = async () => {
    await nextTick();
    if (list.value) list.value.scrollTop = list.value.scrollHeight;
};
watch(() => props.replies.length, gulir);
let timer: number | undefined;
onMounted(() => {
    void gulir();
    timer = window.setInterval(() => router.reload({ only: ['report', 'replies'] }), 15000);
});
onBeforeUnmount(() => window.clearInterval(timer));
</script>

<template>
    <Head :title="`Detail aduan · ${report.title}`" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="`/properties/${kosId}/reports`" :jejak="[{ label: `Aduan ${report.title}` }]" />

        <section class="space-y-2 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold break-words">{{ report.title }}</h2>
                <span class="badge whitespace-nowrap" :class="nada[report.status]">{{ label[report.status] }}</span>
            </div>
            <p class="text-sm text-muted-foreground">Pengadu: {{ report.reporter }}</p>
            <div class="text-sm text-muted-foreground">
                <p>Diajukan {{ tanggal(report.created_at) }}, {{ jam(report.created_at) }}</p>
                <p v-if="report.status === 'selesai' && report.updated_at">Diselesaikan {{ tanggal(report.updated_at) }}, {{ jam(report.updated_at) }}</p>
            </div>
            <div class="pt-2 text-sm">
                <p class="font-semibold">Keterangan aduan</p>
                <p class="break-words whitespace-pre-line">{{ report.body }}</p>
            </div>
            <div v-if="files.length" class="grid gap-3 pt-2 sm:grid-cols-2 lg:grid-cols-3">
                <template v-for="f in files" :key="f.id">
                    <video v-if="f.mime.startsWith('video/')" :src="url(f.id)" controls preload="metadata" class="aspect-video w-full rounded-lg border bg-black" />
                    <a v-else :href="url(f.id)" target="_blank" rel="noopener"><img :src="url(f.id)" alt="Lampiran aduan" class="aspect-video w-full rounded-lg border object-cover" /></a>
                </template>
            </div>
        </section>

        <div class="overflow-hidden rounded-2xl border bg-card">
            <header class="border-b px-5 py-3">
                <p class="font-semibold">Percakapan aduan</p>
                <p v-if="keterangan" class="text-xs text-muted-foreground">{{ keterangan }}</p>
            </header>

            <ul v-if="replies.length" ref="list" class="flex max-h-[26rem] flex-col gap-2 overflow-y-auto p-4 md:px-5">
                <li v-for="p in replies" :key="p.id" class="flex" :class="milikSaya(p) ? 'justify-end' : 'justify-start'">
                    <article class="max-w-[85%] rounded-2xl px-4 py-2 break-words whitespace-pre-wrap md:max-w-[75%]" :class="milikSaya(p) ? 'bg-primary text-primary-foreground' : 'bg-muted'">
                        <p v-if="!milikSaya(p)" class="mb-1 text-xs font-semibold">{{ p.name }}</p>
                        <p class="text-sm">{{ p.body }}</p>
                        <time class="mt-1 block text-right text-[11px] opacity-70" :datetime="p.created_at">{{ jam(p.created_at) }}</time>
                    </article>
                </li>
            </ul>
            <p v-else class="p-5 text-center text-sm text-muted-foreground">Belum ada balasan.</p>

            <p v-if="report.status === 'selesai'" class="border-t px-5 py-3 text-sm">
                Aduan diselesaikan<template v-if="report.updated_at"> pada {{ tanggal(report.updated_at) }}, {{ jam(report.updated_at) }}</template>.
            </p>

            <footer v-else class="space-y-3 border-t p-3 md:px-5">
                <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
                <form class="flex items-end gap-2" @submit.prevent="send">
                    <textarea
                        v-model="reply"
                        rows="1"
                        maxlength="2000"
                        aria-label="Pesan"
                        placeholder="Tulis pesan…"
                        class="block max-h-36 min-h-11! min-w-0 flex-1 resize-none field-sizing-content rounded-lg! py-[11px]! text-sm leading-5"
                        @keydown="onKeydown"
                    ></textarea>
                    <button type="submit" class="min-h-11 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50" :disabled="busy || !reply.trim()">
                        {{ busy ? 'Mengirim…' : 'Kirim' }}
                    </button>
                </form>
                <div class="flex justify-end">
                    <button type="button" class="min-h-10 rounded-full border px-5 text-sm disabled:opacity-50" :disabled="busy" @click="menutup = true">Selesaikan aduan</button>
                </div>
            </footer>
        </div>

        <Dialog :open="menutup" @update:open="(open) => (menutup = open)">
            <DialogContent :aria-describedby="undefined">
                <DialogTitle>Selesaikan aduan</DialogTitle>
                <p class="text-sm text-muted-foreground">Aduan akan ditutup dan tidak dapat dibalas lagi.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full border px-5 py-2 text-sm" @click="menutup = false">Batal</button>
                    <button type="button" class="rounded-full bg-primary px-5 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50" :disabled="busy" @click="kirim('done')">Selesaikan</button>
                </div>
            </DialogContent>
        </Dialog>
    </main>
</template>
