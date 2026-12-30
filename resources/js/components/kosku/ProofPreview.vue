<script setup lang="ts">
import { FileText } from '@lucide/vue';
import { ref } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

defineProps<{ src: string; title: string }>();

const open = ref(false);
const bukanGambar = ref(false);
</script>

<template>
    <button type="button" class="group flex w-full items-center gap-3 rounded-xl border bg-muted/40 p-3 text-left transition hover:border-primary sm:w-72" @click="open = true">
        <span class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-card">
            <img v-if="!bukanGambar" :src="src" alt="" class="size-full object-cover" @error="bukanGambar = true" />
            <FileText v-else class="size-6 text-muted-foreground" aria-hidden="true" />
        </span>
        <span class="min-w-0">
            <span class="block text-sm font-semibold">Bukti transfer</span>
            <span class="block text-xs text-muted-foreground group-hover:text-primary">Klik untuk memperbesar</span>
        </span>
    </button>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Bukti transfer</DialogTitle>
                <DialogDescription>{{ title }}</DialogDescription>
            </DialogHeader>
            <iframe v-if="bukanGambar" :src="src" title="Bukti transfer" class="h-[70vh] w-full rounded-lg border" />
            <img v-else :src="src" alt="Bukti transfer" class="mx-auto max-h-[70vh] rounded-lg object-contain" />
            <a :href="src" target="_blank" rel="noopener" class="text-center text-sm underline">Buka di tab baru</a>
        </DialogContent>
    </Dialog>
</template>
