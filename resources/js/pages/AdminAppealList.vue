<script setup lang="ts">
import AdminAppeals from '@/components/AdminAppeals.vue';
import AdminNav from '@/components/AdminNav.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Banding" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <AdminNav />
        <AdminAppeals />
    </main>
</template>
