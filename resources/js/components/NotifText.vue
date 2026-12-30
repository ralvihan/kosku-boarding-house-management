<script setup lang="ts">
import { computed } from 'vue';
import { kalimat } from '@/lib/Notif';

const props = defineProps<{ item: Parameters<typeof kalimat>[0] }>();
const isi = computed(() => kalimat(props.item));
</script>

<template>
    <span class="break-words text-sm leading-snug font-semibold text-foreground">{{ isi.judul }}</span>
    <span v-if="isi.deskripsi" class="line-clamp-2 break-words text-xs text-muted-foreground">{{ isi.deskripsi }}</span>
</template>
