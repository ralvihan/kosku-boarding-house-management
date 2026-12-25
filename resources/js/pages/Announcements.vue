<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type AnnouncementEdit = {
    editor: string;
    edited_at: string;
    previous_title: string;
    previous_body: string;
};

type Announcement = {
    id: number;
    title: string;
    body: string;
    author: string;
    author_avatar_url: string | null;
    created_at: string;
    edit_history: AnnouncementEdit[];
};

const props = defineProps<{
    kosId: number;
    announcements: Announcement[];
    role: string;
}>();
const announcements = ref([...props.announcements]);
const form = reactive({ title: '', body: '' });
const editForm = reactive({ title: '', body: '' });
const editingId = ref<number | null>(null);
const busy = ref(false);
const busyId = ref<number | null>(null);
const error = ref('');
const message = ref('');
const isStaff = props.role === 'owner' || props.role === 'manager';

function formatTimestamp(value: string) {
    return new Date(value.replace(' ', 'T')).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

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
                : 'Pengumuman gagal dimuat.';
    }
}

async function create() {
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        await api.post(`/kos/${props.kosId}/announcements`, form);
        form.title = '';
        form.body = '';
        message.value = 'Pengumuman berhasil dibuat.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengumuman gagal dibuat.';
    } finally {
        busy.value = false;
    }
}

function startEdit(announcement: Announcement) {
    editingId.value = announcement.id;
    editForm.title = announcement.title;
    editForm.body = announcement.body;
}

function cancelEdit() {
    editingId.value = null;
    editForm.title = '';
    editForm.body = '';
}

async function saveEdit(announcement: Announcement) {
    error.value = '';
    message.value = '';
    busyId.value = announcement.id;
    try {
        await api.put(
            `/kos/${props.kosId}/announcements/${announcement.id}`,
            editForm,
        );
        cancelEdit();
        message.value = 'Pengumuman berhasil diperbarui.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Perubahan pengumuman gagal disimpan.';
    } finally {
        busyId.value = null;
    }
}

async function remove(announcement: Announcement) {
    if (!window.confirm(`Hapus pengumuman "${announcement.title}"?`)) return;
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
        message.value = 'Pengumuman dihapus.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengumuman gagal dihapus.';
    } finally {
        busyId.value = null;
    }
}
</script>

<template>
    <Head title="Pengumuman" />

    <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <Link href="/dashboard" class="text-sm underline">
                    Dashboard
                </Link>
                <h1 class="mt-2 text-2xl font-semibold">Pengumuman</h1>
            </div>
            <Link
                :href="
                    role === 'resident'
                        ? `/kos/${kosId}/my-tenancy`
                        : `/kos/${kosId}/tenancies`
                "
                class="text-sm underline"
            >
                {{ role === 'resident' ? 'Sewa saya' : 'Kelola penghuni' }}
            </Link>
        </header>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <p
            v-if="message"
            role="status"
            class="rounded-lg border border-primary/30 bg-primary/10 p-3 text-sm"
        >
            {{ message }}
        </p>

        <section v-if="isStaff" class="space-y-3 rounded-xl border bg-card p-5">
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
                    class="min-h-10 w-fit rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    {{ busy ? 'Mengirim…' : 'Kirim pengumuman' }}
                </button>
            </form>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Pengumuman kos</h2>
                <span class="text-sm text-muted-foreground">
                    {{ announcements.length }} pengumuman
                </span>
            </div>

            <article
                v-for="announcement in announcements"
                :key="announcement.id"
                class="space-y-3 rounded-lg border p-4"
            >
                <form
                    v-if="editingId === announcement.id"
                    class="grid gap-3"
                    @submit.prevent="saveEdit(announcement)"
                >
                    <label class="grid gap-1 text-sm">
                        Judul
                        <input
                            v-model="editForm.title"
                            required
                            maxlength="150"
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Isi
                        <textarea
                            v-model="editForm.body"
                            required
                            maxlength="20000"
                            rows="5"
                            class="rounded-md border bg-background p-3"
                        />
                    </label>
                    <div class="flex gap-2">
                        <button
                            type="submit"
                            :disabled="busyId === announcement.id"
                            class="min-h-9 rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50"
                        >
                            Simpan
                        </button>
                        <button
                            type="button"
                            :disabled="busyId === announcement.id"
                            class="min-h-9 rounded-full border px-4 text-sm"
                            @click="cancelEdit"
                        >
                            Batal
                        </button>
                    </div>
                </form>

                <template v-else>
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <h3 class="font-semibold">{{ announcement.title }}</h3>
                        <div v-if="isStaff" class="flex gap-2">
                            <button
                                type="button"
                                :disabled="busyId === announcement.id"
                                class="rounded-full border px-3 py-1 text-xs disabled:opacity-50"
                                @click="startEdit(announcement)"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                :disabled="busyId === announcement.id"
                                class="rounded-full border border-destructive/50 px-3 py-1 text-xs text-destructive disabled:opacity-50"
                                @click="remove(announcement)"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                    <div
                        class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                    >
                        <img
                            v-if="announcement.author_avatar_url"
                            :src="announcement.author_avatar_url"
                            alt=""
                            class="size-6 rounded-full object-cover"
                        />
                        <span>{{ announcement.author }}</span>
                        <span
                            >·
                            {{ formatTimestamp(announcement.created_at) }}</span
                        >
                    </div>
                    <p class="text-sm break-words whitespace-pre-wrap">
                        {{ announcement.body }}
                    </p>
                    <details
                        v-if="announcement.edit_history.length"
                        class="border-t pt-3 text-sm"
                    >
                        <summary class="cursor-pointer font-medium">
                            Riwayat edit ({{
                                announcement.edit_history.length
                            }})
                        </summary>
                        <div
                            v-for="(edit, index) in announcement.edit_history"
                            :key="`${edit.edited_at}-${index}`"
                            class="mt-3 rounded-lg bg-muted/50 p-3"
                        >
                            <strong class="text-xs">
                                Diedit oleh {{ edit.editor }} ·
                                {{ formatTimestamp(edit.edited_at) }}
                            </strong>
                            <p class="mt-2">
                                <span class="text-muted-foreground"
                                    >Judul sebelumnya:</span
                                >
                                {{ edit.previous_title }}
                            </p>
                            <p class="mt-1 break-words whitespace-pre-wrap">
                                <span class="text-muted-foreground"
                                    >Isi sebelumnya:</span
                                >
                                {{ edit.previous_body }}
                            </p>
                        </div>
                    </details>
                </template>
            </article>
            <p
                v-if="announcements.length === 0"
                class="py-6 text-center text-sm text-muted-foreground"
            >
                Belum ada pengumuman.
            </p>
        </section>
    </main>
</template>
