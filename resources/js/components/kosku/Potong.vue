<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{ teks?: string | number | null; maks?: number }>(), { teks: '', maks: 24 });
const penuh = computed(() => String(props.teks ?? '').trim());
const terpotong = computed(() => penuh.value.length > props.maks);
</script>

<template>
    <span :title="terpotong ? penuh : undefined">{{ terpotong ? `${penuh.slice(0, maks).trimEnd()}...` : penuh }}</span>
</template>
