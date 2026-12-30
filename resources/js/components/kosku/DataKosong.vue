<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ ikon: Component }>();
</script>

<template>
    <div class="flex w-full flex-col items-center justify-center gap-3 py-6 text-center text-sm font-normal text-muted-foreground">
        <component :is="ikon" class="size-14 opacity-60" :stroke-width="1.5" aria-hidden="true" />
        <span><slot /></span>
    </div>
</template>
