<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Member = {
    user_id: number;
    name: string;
    avatar_url: string | null;
    email: string;
    phone: string | null;
    role: 'owner' | 'manager';
};

const props = defineProps<{ kosId: number; members: Member[] }>();
const members = ref([...props.members]);
const code = ref('');
const busyId = ref<number | null>(null);
const error = ref('');
const message = ref('');

async function invite() {
    error.value = '';
    message.value = '';
    try {
        const result = await api.post(`/kos/${props.kosId}/invites`);
        code.value = result.code;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Kode undangan gagal dibuat.';
    }
}

async function remove(member: Member) {
    if (!window.confirm(`Keluarkan ${member.name} sebagai pengelola?`)) return;
    error.value = '';
    message.value = '';
    busyId.value = member.user_id;
    try {
        await api.delete(`/kos/${props.kosId}/members/${member.user_id}`);
        members.value = members.value.filter(
            (current) => current.user_id !== member.user_id,
        );
        message.value = `${member.name} sudah dikeluarkan dari kos.`;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengelola gagal dikeluarkan.';
    } finally {
        busyId.value = null;
    }
}
</script>

<template>
    <Head title="Pengelola kos" />

    <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <header>
            <Link :href="`/kos/${kosId}/dashboard`" class="text-sm underline">
                Ringkasan kos
            </Link>
            <h1 class="mt-2 text-2xl font-semibold">Pengelola kos</h1>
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

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Undang pengelola</h2>
            <p class="text-sm text-muted-foreground">
                Kode berlaku 7 hari dan hanya bisa digunakan sekali.
            </p>
            <button
                type="button"
                class="min-h-9 rounded-full bg-primary px-4 text-sm text-primary-foreground"
                @click="invite"
            >
                Buat kode undangan
            </button>
            <p v-if="code" role="status" class="rounded-lg border p-3 text-sm">
                Kode undangan:
                <code class="font-bold tracking-wider">{{ code }}</code>
                <span class="text-muted-foreground">
                    — bagikan kepada calon pengelola.</span
                >
            </p>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Anggota pengelola</h2>
            <div
                v-for="member in members"
                :key="member.user_id"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
            >
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ member.name }}</p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ member.email }}
                        <span v-if="member.phone"> · {{ member.phone }}</span>
                    </p>
                </div>
                <span class="rounded-full border px-3 py-1 text-xs">
                    {{ member.role === 'owner' ? 'Pemilik' : 'Pengelola' }}
                </span>
                <button
                    v-if="member.role === 'manager'"
                    type="button"
                    :disabled="busyId === member.user_id"
                    class="min-h-9 rounded-full border border-destructive/40 px-4 text-sm text-destructive disabled:opacity-50"
                    @click="remove(member)"
                >
                    {{
                        busyId === member.user_id
                            ? 'Mengeluarkan…'
                            : 'Keluarkan'
                    }}
                </button>
            </div>
            <p
                v-if="members.length === 0"
                class="text-sm text-muted-foreground"
            >
                Belum ada pengelola.
            </p>
        </section>
    </main>
</template>
