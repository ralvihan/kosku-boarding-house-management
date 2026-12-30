<script setup lang="ts">
import KosDetail from '@/pages/KosDetail.vue';

defineProps<{ slug: string; kos: { id: number; name: string } }>();
</script>

<template>
    <KosDetail :slug="slug" :kos="kos" only-reviews />
</template>
