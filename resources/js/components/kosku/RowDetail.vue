<script setup lang="ts">
import { Eye } from '@lucide/vue';
import { ref } from 'vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

defineProps<{ title: string; rows: Array<[string, string | number | null | undefined]> }>();
const open = ref(false);
</script>

<template>
    <button type="button" class="icon-action" title="Lihat detail" :aria-label="title" @click="open = true">
        <Eye class="size-4" />
    </button>
    <Dialog :open="open" @update:open="(value) => (open = value)">
        <DialogContent class="max-h-[90vh] overflow-y-auto text-left" :aria-describedby="undefined">
            <DialogTitle>{{ title }}</DialogTitle>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm whitespace-normal">
                <template v-for="[label, value] in rows" :key="label">
                    <dt class="text-muted-foreground">{{ label }}</dt>
                    <dd class="break-words whitespace-pre-line">{{ value || '-' }}</dd>
                </template>
            </dl>
        </DialogContent>
    </Dialog>
</template>
