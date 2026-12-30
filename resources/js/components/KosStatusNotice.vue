<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const kos = computed(() => page.props.currentKos as { slug: string; role: string; status: string; status_note: string | null } | null);
const judul: Record<string, string> = { suspended: 'Kos ini sedang ditangguhkan', inactive: 'Kos ini dinonaktifkan' };
</script>

<template>
    <div v-if="kos && judul[kos.status]" role="status" class="mx-4 mt-4 rounded-2xl border border-destructive bg-card p-4 text-sm md:mx-8">
        <p class="font-semibold text-destructive">{{ judul[kos.status] }}</p>
        <p class="mt-1 break-words">Alasan: {{ kos.status_note || 'Belum ada catatan dari admin.' }}</p>
        <Link v-if="kos.status === 'suspended' && kos.role === 'owner'" :href="`/properties/${kos.slug}/appeal`" class="mt-3 inline-block rounded-full bg-primary px-4 py-2 font-semibold text-white">Ajukan banding</Link>
    </div>
</template>
