<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { nextTick, ref } from 'vue';

const items = defineModel<string[]>({ required: true });
const props = defineProps<{ label: string; placeholder: string; addLabel: string; maxItems: number; maxLength: number }>();
const root = ref<HTMLElement | null>(null);

async function add() {
    if (items.value.length >= props.maxItems) return;
    items.value = [...items.value, ''];
    await nextTick();
    root.value?.querySelector<HTMLInputElement>('li:last-child input')?.focus();
}
</script>

<template>
    <fieldset ref="root" class="grid content-start gap-2">
        <legend class="mb-1 text-sm font-medium">{{ label }}</legend>
        <ul class="grid gap-2">
            <li v-for="(_, index) in items" :key="index" class="flex gap-2">
                <input
                    v-model="items[index]"
                    :placeholder="placeholder"
                    :maxlength="maxLength"
                    :aria-label="`${label} ${index + 1}`"
                    class="min-h-10 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm"
                    @keydown.enter.prevent="add"
                />
                <button type="button" class="rounded-md border px-3 text-destructive" :aria-label="`Hapus ${label} ${index + 1}`" @click="items = items.filter((__, i) => i !== index)">
                    <Trash2 class="size-4" />
                </button>
            </li>
        </ul>
        <button type="button" class="inline-flex w-fit items-center gap-1 rounded-full border px-4 py-2 text-sm font-medium disabled:opacity-50" :disabled="items.length >= maxItems" @click="add">
            <Plus class="size-4" /> {{ addLabel }}
        </button>
    </fieldset>
</template>
