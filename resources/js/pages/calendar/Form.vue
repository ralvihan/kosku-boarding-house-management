<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{ event: { id: number; title: string; date: string; time: string | null; note: string | null } | null }>();
const form = useForm({ title: props.event?.title ?? '', date: props.event?.date?.slice(0, 10) ?? new URLSearchParams(window.location.search).get('date') ?? '', time: props.event?.time ?? '', note: props.event?.note ?? '' });
const simpan = () => (props.event ? form.put(`/calendar/${props.event.id}`) : form.post('/calendar'));
const kotak = 'min-h-10 rounded-md border bg-background px-3';
</script>

<template>
    <Head :title="event ? 'Ubah acara' : 'Tambah acara'" />
    <main class="w-full space-y-5 p-4 md:p-8">
        <Jejak href="/calendar" :jejak="[{ label: event ? `Ubah ${event.title}` : 'Tambah acara' }]" />
        <form class="grid gap-3 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="simpan">
            <label class="grid gap-1 text-sm sm:col-span-2">Judul<input v-model="form.title" required maxlength="100" :class="kotak" /></label>
            <label class="grid gap-1 text-sm">Tanggal<input v-model="form.date" type="date" required :class="kotak" /></label>
            <label class="grid gap-1 text-sm">Jam (opsional)<input v-model="form.time" type="time" :class="kotak" /></label>
            <label class="grid gap-1 text-sm sm:col-span-2">Catatan<textarea v-model="form.note" maxlength="500" rows="3" :class="kotak" /></label>
            <p v-for="(pesan, k) in form.errors" :key="k" class="text-sm text-destructive sm:col-span-2">{{ pesan }}</p>
            <div class="flex justify-end sm:col-span-2"><button :disabled="form.processing" class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground">Simpan</button></div>
        </form>
    </main>
</template>
