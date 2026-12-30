<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import { Head, router } from '@inertiajs/vue3';
import AppealThread from '@/components/AppealThread.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import { tanggal } from '@/lib/waktu';

defineProps<{
    requestId: number;
    kosName: string;
    status: string;
    type: 'registration' | 'suspension';
    reviewNote: string | null;
    applicant: string;
    city: string;
    createdAt: string;
    reviewedAt: string | null;
    backUrl: string;
}>();
</script>

<template>
    <Head :title="`Detail pengajuan · ${kosName}`" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="backUrl" :jejak="[{ label: `Banding ${kosName}` }]" />

        <section class="space-y-2 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">{{ kosName }}</h2>
                <StatusBadge :status="status" />
            </div>
            <p class="text-sm text-muted-foreground">Pemohon: {{ applicant }} · {{ city }}</p>
            <div class="text-sm text-muted-foreground">
                <p>Diajukan {{ tanggal(createdAt) }}</p>
                <p v-if="reviewedAt">Diputuskan {{ tanggal(reviewedAt) }}</p>
            </div>
            <div class="pt-2 text-sm">
                <p class="font-semibold">{{ type === 'suspension' ? 'Alasan penangguhan' : status === 'approved' ? 'Catatan persetujuan' : status === 'rejected' ? 'Catatan penolakan' : 'Catatan admin' }}</p>
                <p class="break-words whitespace-pre-line">{{ reviewNote || 'Tidak ada catatan.' }}</p>
            </div>
        </section>

        <AppealThread :request-id="requestId" @approved="router.reload()" />
    </main>
</template>
