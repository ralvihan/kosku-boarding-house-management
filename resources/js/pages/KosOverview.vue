<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BentoDashboard from '@/components/BentoDashboard.vue';

defineProps<{
    kos: { id: number; name: string };
    role: string;
    ratings: Record<string, number>;
    summary: InstanceType<typeof BentoDashboard>['$props']['summary'];
}>();
</script>

<template>
    <Head :title="`Dashboard ${kos.name}`" />

    <main class="mx-auto w-full max-w-none p-4 md:p-8">
        <BentoDashboard :kos-id="kos.id" :role="role" :summary="summary" :ratings="ratings" />
    </main>
</template>
