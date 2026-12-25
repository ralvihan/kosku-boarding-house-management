<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex min-h-svh items-center justify-center bg-field p-4">
        <main
            class="flex w-full max-w-[400px] flex-col gap-6 rounded-2xl border bg-card p-6 shadow-lg shadow-black/5 sm:p-8"
        >
            <header class="flex flex-col items-center gap-4 text-center">
                <Link
                    :href="home()"
                    class="brand"
                    aria-label="Kembali ke beranda KosKu"
                >
                    <span class="brand-mark">K</span>
                    <span>Kos<span class="brand-accent">Ku</span></span>
                </Link>
                <div v-if="title || description" class="flex flex-col gap-1.5">
                    <h1 class="m-0 text-2xl font-bold">{{ title }}</h1>
                    <p
                        v-if="description"
                        class="m-0 text-sm text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>
            </header>
            <div>
                <slot />
            </div>
        </main>
    </div>
</template>
