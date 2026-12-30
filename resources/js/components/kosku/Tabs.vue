<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted } from 'vue';

const props = defineProps<{ modelValue: string; tabs: Array<{ id: string; label: string; count?: number }> }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

function pilih(id: string) {
    emit('update:modelValue', id);

    const ids = props.tabs.map((tab) => tab.id);
    const parts = window.location.pathname.split('/');

    if (ids.includes(parts.at(-1) ?? '')) parts.pop();
    if (id !== ids[0]) parts.push(id);

    router.replace({ url: parts.join('/'), preserveState: true, preserveScroll: true });
}

onMounted(() => {
    const id = window.location.pathname.split('/').pop() ?? '';
    if (props.tabs.some((tab) => tab.id === id)) emit('update:modelValue', id);
});
</script>

<template>
    <div class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-full border bg-card p-1" role="tablist">
        <button v-for="tab in tabs" :key="tab.id" type="button" role="tab" :aria-selected="modelValue === tab.id"
            class="flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium whitespace-nowrap"
            :class="modelValue === tab.id ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'" @click="pilih(tab.id)">
            {{ tab.label }}
            <span v-if="tab.count" class="min-w-5 rounded-full bg-destructive px-1 text-center text-xs leading-5 text-white">{{ tab.count }}</span>
        </button>
    </div>
</template>
