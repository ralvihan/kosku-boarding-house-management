<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    kosId: number;
    role: 'owner' | 'resident';
    residents: Array<{
        name: string;
        room_number: string;
        avatar_url: string | null;
    }>;
}>();
</script>

<template>
    <Head title="Penghuni kos" />

    <main class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header>
            <Link
                :href="
                    role === 'owner'
                        ? `/kos/${kosId}/tenancies`
                        : `/kos/${kosId}/my-tenancy`
                "
                class="text-sm underline"
            >
                Kembali
            </Link>
            <h1 class="mt-3 text-2xl font-semibold">Penghuni kos</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Hanya penghuni aktif yang memilih tampil di direktori.
            </p>
        </header>

        <p
            v-if="residents.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Belum ada penghuni aktif atau penghuni memilih menyembunyikan
            namanya.
        </p>

        <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <article
                v-for="resident in residents"
                :key="`${resident.room_number}-${resident.name}`"
                class="flex items-center gap-3 rounded-xl border bg-card p-4"
            >
                <img
                    v-if="resident.avatar_url"
                    :src="resident.avatar_url"
                    alt=""
                    class="size-10 rounded-full object-cover"
                />
                <span
                    v-else
                    aria-hidden="true"
                    class="flex size-10 items-center justify-center rounded-full bg-muted"
                >
                    ⌂
                </span>
                <span>
                    <span class="block text-xs text-muted-foreground">
                        Kamar {{ resident.room_number }}
                    </span>
                    <strong class="text-sm">{{ resident.name }}</strong>
                </span>
            </article>
        </div>

        <p v-if="role === 'resident'" class="text-xs text-muted-foreground">
            Nama penghuni lain ditampilkan dengan sensor. Kamu dapat
            menyembunyikan namamu melalui menu sewa.
        </p>
        <p v-else class="text-xs text-muted-foreground">
            Sebagai pemilik, kamu dapat melihat nama lengkap termasuk penghuni
            yang memilih untuk menyembunyikan diri.
        </p>
    </main>
</template>
