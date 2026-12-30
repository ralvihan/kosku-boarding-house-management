<script setup lang="ts">
import { Megaphone, Pencil, Trash2 } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import { konfirmasi } from '@/services/konfirmasi';
import { jam, keDate } from '@/lib/waktu';
import NotifAvatar from '@/components/NotifAvatar.vue';
import Flash from '@/components/kosku/Flash.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Announcement = {
    id: number;
    title: string;
    body: string;
    author: string;
    author_avatar_url: string | null;
    created_at: string;
};

const props = defineProps<{
    kosId: number;
    announcements: Announcement[];
    role: string;
}>();
const announcements = ref([...props.announcements]);
const form = reactive({ title: '', body: '' });
const editForm = reactive({ title: '', body: '' });
const busy = ref(false);
const path = usePage().url.split('?')[0];
const creating = path.endsWith('/create');
const editId = Number(path.match(/\/announcements\/(\d+)\/edit$/)?.[1]) || null;
const diedit = props.announcements.find((item) => item.id === editId);
if (diedit) {
    editForm.title = diedit.title;
    editForm.body = diedit.body;
}
const busyId = ref<number | null>(null);
const error = ref('');
const message = ref('');
const isStaff = props.role === 'owner' || props.role === 'manager';

function labelHari(value: string) {
    const date = keDate(value);
    const selisih = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(date).setHours(0, 0, 0, 0)) / 86400000);
    if (selisih === 0) return 'Hari ini';
    if (selisih === 1) return 'Kemarin';
    return date.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

// Terbaru di atas, dikelompokkan per hari.
const kelompok = computed(() => {
    const hasil = new Map<string, Announcement[]>();
    const urut = [...announcements.value].sort((a, b) => keDate(b.created_at).getTime() - keDate(a.created_at).getTime());
    for (const item of urut) {
        const label = labelHari(item.created_at);
        hasil.set(label, [...(hasil.get(label) ?? []), item]);
    }
    return [...hasil].map(([label, list]) => ({ label, list }));
});

async function load() {
    error.value = '';
    try {
        announcements.value = await api.get(
            `/kos/${props.kosId}/announcements`,
        );
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengumuman tidak dapat dimuat. Silakan coba kembali.';
    }
}

async function create() {
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        await api.post(`/kos/${props.kosId}/announcements`, form);
        router.visit(`/properties/${props.kosId}/announcements`);
        return;
        form.title = '';
        form.body = '';
        message.value = 'Pengumuman berhasil dibuat.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengumuman tidak dapat dibuat. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

async function saveEdit() {
    error.value = '';
    busy.value = true;
    try {
        await api.put(`/kos/${props.kosId}/announcements/${editId}`, editForm);
        router.visit(`/properties/${props.kosId}/announcements`);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Perubahan pengumuman tidak dapat disimpan. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

async function remove(announcement: Announcement) {
    if (!await konfirmasi(`Hapus pengumuman "${announcement.title}"?`)) return;
    error.value = '';
    message.value = '';
    busyId.value = announcement.id;
    try {
        await api.delete(
            `/kos/${props.kosId}/announcements/${announcement.id}`,
        );
        announcements.value = announcements.value.filter(
            (item) => item.id !== announcement.id,
        );
        message.value = 'Pengumuman berhasil dihapus.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengumuman tidak dapat dihapus. Silakan coba kembali.';
    } finally {
        busyId.value = null;
    }
}
</script>

<template>
    <Head title="Pengumuman" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak v-if="creating && isStaff" :href="`/properties/${props.kosId}/announcements`" :jejak="[{ label: 'Buat pengumuman' }]" />

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <section v-if="creating && isStaff" class="space-y-3 rounded-xl border bg-card p-5">
<h2 class="font-semibold">Buat pengumuman</h2>
            <form class="grid gap-3" @submit.prevent="create">
                <label class="grid gap-1 text-sm">
                    Judul
                    <input
                        v-model="form.title"
                        required
                        maxlength="150"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Isi
                    <textarea
                        v-model="form.body"
                        required
                        maxlength="20000"
                        rows="5"
                        class="rounded-md border bg-background p-3"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="busy"
                    class="min-h-10 w-fit justify-self-end rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    {{ busy ? 'Mengirim…' : 'Kirim pengumuman' }}
                </button>
            </form>
        </section>

        <template v-if="editId && isStaff">
            <Jejak :href="`/properties/${props.kosId}/announcements`" :jejak="[{ label: 'Edit pengumuman' }]" />
            <section class="space-y-3 rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Edit pengumuman</h2>
                <form v-if="diedit" class="grid gap-3" @submit.prevent="saveEdit">
                    <label class="grid gap-1 text-sm">
                        Judul
                        <input v-model="editForm.title" required maxlength="150" class="min-h-10 rounded-md border bg-background px-3" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Isi
                        <textarea v-model="editForm.body" required maxlength="20000" rows="5" class="rounded-md border bg-background p-3" />
                    </label>
                    <button type="submit" :disabled="busy" class="min-h-10 w-fit justify-self-end rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50">
                        {{ busy ? 'Menyimpan…' : 'Simpan perubahan' }}
                    </button>
                </form>
                <p v-else class="text-sm text-muted-foreground">Pengumuman tidak ditemukan.</p>
            </section>
        </template>

        <section v-if="!creating && !(editId && isStaff)" class="space-y-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Pengumuman kos</h2>
                <Link v-if="isStaff" :href="`/properties/${props.kosId}/announcements/create`" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Buat pengumuman</Link>
            </div>

            <div v-for="grup in kelompok" :key="grup.label" class="space-y-2">
                <h3 class="text-sm font-semibold">{{ grup.label }}</h3>
                <article v-for="announcement in grup.list" :key="announcement.id" class="rounded-xl border bg-card p-4">
                <div class="flex items-start gap-3">
                    <NotifAvatar type="announcement" :actor="{ name: announcement.author, avatar_url: announcement.author_avatar_url }" />
                    <div class="grid min-w-0 flex-1 gap-1">
                        <h4 class="text-sm font-semibold break-words">{{ announcement.title }}</h4>
                        <small class="text-xs text-muted-foreground">{{ announcement.author }} · {{ jam(announcement.created_at) }}</small>
                        <p class="text-sm break-words whitespace-pre-wrap text-muted-foreground">{{ announcement.body }}</p>
                    </div>
                    <div v-if="isStaff" class="flex shrink-0 gap-2">
                        <Link :href="`/properties/${props.kosId}/announcements/${announcement.id}/edit`" class="icon-action" title="Edit" aria-label="Edit pengumuman"><Pencil class="size-4" /></Link>
                        <button type="button" :disabled="busyId === announcement.id" class="icon-action danger" title="Hapus" aria-label="Hapus pengumuman" @click="remove(announcement)"><Trash2 class="size-4" /></button>
                    </div>
                </div>
                </article>
            </div>
            <div
                v-if="announcements.length === 0"
                class="py-6 text-center text-sm text-muted-foreground"
            ><DataKosong :ikon="Megaphone">Belum ada pengumuman.</DataKosong></div>
        </section>
    </main>
</template>

