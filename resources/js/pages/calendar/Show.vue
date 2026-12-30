<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import { tanggal } from '@/lib/waktu';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{ event: { id: number; title: string; date: string; time: string | null; note: string | null } }>();
const yakin = ref(false);
const hapus = (id: number) => (yakin.value ? router.delete(`/calendar/${id}`) : (yakin.value = true));
</script>

<template>
    <Head :title="event.title" />
    <main class="w-full space-y-5 p-4 md:p-8">
        <Jejak href="/calendar" :jejak="[{ label: event.title }]" />
        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">{{ event.title }}</h2>
            <p class="text-sm text-muted-foreground">{{ tanggal(event.date) }} {{ event.time }}</p>
            <p class="text-sm whitespace-pre-line">{{ event.note || '-' }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="min-h-10 rounded-full border px-5 text-sm" @click="hapus(event.id)">{{ yakin ? 'Yakin hapus?' : 'Hapus' }}</button>
                <Link :href="`/calendar/${event.id}/edit`" class="inline-flex min-h-10 items-center rounded-full bg-primary px-5 text-sm text-primary-foreground">Ubah</Link>
            </div>
        </section>
    </main>
</template>
