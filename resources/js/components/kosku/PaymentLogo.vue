<script setup lang="ts">
defineProps<{ name: string; src?: string | null }>();
</script>

<template>
    <span class="flex h-10 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-white p-1">
        <img v-if="src" :src="src" :alt="name" class="max-h-full max-w-full object-contain" />
        <span v-else class="text-xs font-bold text-neutral-700">{{ name.slice(0, 3).toUpperCase() }}</span>
    </span>
</template>
