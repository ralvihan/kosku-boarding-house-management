<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';

const props = defineProps<{ judul: string; baris: Array<[string, string | number | null | undefined]> }>();

function buka() {
    sessionStorage.setItem('kosku-detail', JSON.stringify({ judul: props.judul, baris: props.baris }));
    router.visit('/detail');
}
</script>

<template>
    <button type="button" class="icon-action" title="Lihat detail" :aria-label="`Lihat detail ${judul}`" @click="buka">
        <Eye class="size-4" />
    </button>
</template>
