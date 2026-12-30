<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import FaqView from '@/components/kosku/FaqView.vue';
import PublicPage from '@/components/kosku/PublicPage.vue';
</script>

<template>
    <Head title="FAQ" />
    <PublicPage>
        <FaqView judul="FAQ" />
    </PublicPage>
</template>
