<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft } from '@lucide/vue';

// href kosong = kembali ke halaman sebelumnya. jejak = urutan halaman di dalam menu ini.
defineProps<{ href?: string; jejak: { label: string; href?: string }[] }>();
const mundur = () => window.history.back();
</script>

<template>
    <nav aria-label="Jejak halaman" class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
        <Link v-if="href" :href="href" class="back-link hover:text-foreground"><ChevronLeft class="size-4" aria-hidden="true" />Kembali</Link>
        <button v-else type="button" class="back-link hover:text-foreground" @click="mundur"><ChevronLeft class="size-4" aria-hidden="true" />Kembali</button>
        <template v-for="(item, i) in jejak" :key="i">
            <span aria-hidden="true">/</span>
            <Link v-if="item.href" :href="item.href" class="hover:text-foreground">{{ item.label }}</Link>
            <span v-else class="min-w-0 break-words text-foreground" aria-current="page">{{ item.label }}</span>
        </template>
    </nav>
</template>
