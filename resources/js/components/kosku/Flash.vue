<script setup lang="ts">
import { watch } from 'vue';
import { notify, type Tone } from '@/lib/toast';

const props = defineProps<{ modelValue: string; tone?: Tone }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

watch(
    () => props.modelValue,
    (text) => {
        if (!text) return;
        notify(text, props.tone);
        emit('update:modelValue', '');
    },
    { immediate: true },
);
</script>

<template><span hidden /></template>
