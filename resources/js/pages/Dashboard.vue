<script setup lang="ts">
import { Building2 } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Flash from '@/components/kosku/Flash.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Greeting from '@/components/kosku/Greeting.vue';
import KosFolderCard from '@/components/kosku/KosFolderCard.vue';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps<{
    kos: Array<{
        id: number;
        name: string;
        city: string;
        district: string | null;
        photo_url: string | null;
        gender_type: string;
        rooms_count: number;
        occupied_count: number;
        status: string;
        role: string;
        alert_count: number;
    }>;
    requests: Array<{
        id: number;
        kos_name: string;
        city: string;
        status: string;
        review_note: string | null;
    }>;
}>();

const roleLabels: Record<string, string> = {
    owner: 'Pemilik',
    manager: 'Pengelola',
    resident: 'Penghuni',
};

const showAll = ref(false);
const shownKos = computed(() => (showAll.value ? props.kos : props.kos.slice(0, 6)));
const error = ref('');
const inviteCode = ref('');
const home = (item: { id: number; role: string }) =>
    `/properties/${item.id}/${item.role === 'resident' ? 'my-tenancy' : 'dashboard'}`;

async function acceptInvite() {
    error.value = '';

    try {
        const result = await api.post('/invites/accept', {
            code: inviteCode.value,
        });
        inviteCode.value = '';
        if (result?.id) router.visit(`/properties/${result.id}/rooms`);
        else router.reload({ only: ['kos', 'requests'] });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Kode undangan tidak dapat digunakan.';
    }
}

</script>

<template>
    <Head title="Beranda" />

    <section class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Greeting />
            <Link href="/register-property" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">
                Daftarkan kos baru
            </Link>
        </div>
        <Flash v-model="error" tone="bad" />

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="space-y-4">
                <h2 class="text-lg font-semibold">Daftar Kos</h2>
                <div v-if="kos.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <KosFolderCard v-for="item in shownKos" :key="item.id" :kos="item" :href="home(item)" :role="roleLabels[item.role] ?? item.role" />
                </div>
                <div v-else class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"><DataKosong :ikon="Building2">Akun ini belum terhubung dengan kos.</DataKosong></div>
                <button v-if="kos.length > 6" type="button" class="mx-auto block rounded-full border px-5 py-2 text-sm font-medium" :aria-expanded="showAll" @click="showAll = !showAll">
                    {{ showAll ? 'Tampilkan lebih sedikit' : `Lihat semua (${kos.length})` }}
                </button>
            </div>

            <section class="flex flex-col justify-center rounded-[2rem] border bg-card p-6 lg:mt-11 lg:aspect-square">
                <h2 class="text-lg font-semibold">Gabung ke kos</h2>
                <p class="mt-1 text-sm text-muted-foreground">Masukkan kode undangan pengelola dari pemilik kos.</p>
                <form class="mt-4 grid gap-3" @submit.prevent="acceptInvite">
                    <input data-isi="kode" v-model="inviteCode" required maxlength="32" autocomplete="off" class="min-h-10 w-full rounded-xl border px-3 uppercase" aria-label="Kode undangan" placeholder="KODE UNDANGAN" />
                    <button type="submit" class="min-h-10 justify-self-end rounded-full bg-primary px-5 text-sm font-semibold text-white">Gabung ke kos</button>
                </form>
            </section>
        </div>
    </section>
</template>
