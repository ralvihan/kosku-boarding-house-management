<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import { Head } from '@inertiajs/vue3';

const data: { judul: string; baris: Array<[string, string | number | null]> } | null = JSON.parse(sessionStorage.getItem('kosku-detail') ?? 'null');
const kembali = () => window.history.back();
</script>

<template>
    <Head title="Detail" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak  :jejak="[{ label: data ? [data.judul, data.baris[0]?.[1]].filter(Boolean).join(' ') : 'Detail' }]" />
        <section class="w-full space-y-5 rounded-xl border bg-card p-6">
            <p v-if="!data" class="text-sm text-muted-foreground">Data tidak ditemukan. Buka lagi dari tabelnya.</p>
            <template v-else>
                <h2 class="border-b pb-4 text-lg font-semibold">{{ data.judul }}</h2>
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div v-for="[label, nilai] in data.baris" :key="label">
                        <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                        <dd class="mt-0.5 break-words whitespace-pre-line">{{ nilai || '-' }}</dd>
                    </div>
                </dl>
            </template>
        </section>
    </main>
</template>

