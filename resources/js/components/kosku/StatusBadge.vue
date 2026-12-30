<script setup lang="ts">
import { nada } from '@/lib/status';

const props = defineProps<{ status: string }>();
const labels: Record<string, string> = {
    verified: 'Terverifikasi',
    approved: 'Disetujui',
    pending: 'Menunggu',
    rejected: 'Ditolak',
    suspended: 'Ditangguhkan',
    inactive: 'Dinonaktifkan',
    deactivation: 'Menunggu nonaktif',
    confirmed: 'Terkonfirmasi',
};
</script>

<template>
    <span class="badge whitespace-nowrap" :class="nada(props.status)">{{ labels[props.status] ?? props.status }}</span>
</template>
