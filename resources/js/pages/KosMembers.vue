<script setup lang="ts">
import { Users } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import { konfirmasi } from '@/services/konfirmasi';
import Flash from '@/components/kosku/Flash.vue';
import { Head } from '@inertiajs/vue3';
import { UserMinus } from '@lucide/vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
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
                : 'Kode undangan tidak dapat dibuat. Silakan coba kembali.';
    }
}

async function remove(member: Member) {
    if (!await konfirmasi(`Keluarkan ${member.name} sebagai pengelola?`, 'Keluarkan')) return;
    error.value = '';
    message.value = '';
    busyId.value = member.user_id;
    try {
        await api.delete(`/kos/${props.kosId}/members/${member.user_id}`);
        members.value = members.value.filter(
            (current) => current.user_id !== member.user_id,
        );
        message.value = `${member.name} telah dikeluarkan dari kos.`;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengelola tidak dapat dikeluarkan. Silakan coba kembali.';
    } finally {
        busyId.value = null;
    }
}
</script>

<template>
    <Head title="Pengelola kos" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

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
            <DataTable :items="members" :search-keys="['name', 'email', 'phone']" search-placeholder="Cari nama, email, atau nomor HP..." v-slot="{ items: baris }">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="bg-muted/50">
                            <tr>
                                <th class="p-3">Nama</th>
                                <th class="p-3">Email</th>
                                <th class="p-3">Nomor HP</th>
                                <th class="mid p-3">Peran</th>
                                <th class="mid p-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in baris" :key="member.user_id" class="border-t">
                                <td class="p-3"><UserIdentity :name="member.name" :avatar-url="member.avatar_url ?? ''" /></td>
                                <td class="p-3"><Potong :teks="member.email" :maks="28" /></td>
                                <td class="p-3">{{ member.phone || '-' }}</td>
                                <td class="mid p-3"><span class="badge">{{ member.role === 'owner' ? 'Pemilik' : 'Pengelola' }}</span></td>
                                <td class="mid p-3">
                                    <button v-if="member.role === 'manager'" type="button" class="icon-action" title="Keluarkan" :aria-label="`Keluarkan ${member.name}`" :disabled="busyId === member.user_id" @click="remove(member)">
                                        <UserMinus class="size-4" />
                                    </button>
                                    <span v-else class="text-muted-foreground">-</span>
                                </td>
                            </tr>
                            <tr v-if="!baris.length">
                                <td colspan="5" class="p-8 text-center text-muted-foreground"><DataKosong :ikon="Users">Belum ada pengelola.</DataKosong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </DataTable>
        </section>
    </main>
</template>
