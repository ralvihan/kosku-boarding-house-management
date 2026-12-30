<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

defineProps<{ title: string; text: string; action: string; href: string }>();
</script>

<template>
    <article class="relative overflow-hidden rounded-3xl bg-[#1c1917] p-6 text-white">
        <div class="absolute inset-x-0 bottom-0 h-2/3 bg-gradient-to-t from-[#d9623b]/60 to-transparent"></div>
        <div class="relative flex items-center gap-2 text-lg font-bold">
            <AppLogoIcon class="size-7 text-[#e9764c]" /> KosKu
        </div>
        <h3 class="relative mt-4 text-2xl leading-tight font-bold">{{ title }}</h3>
        <div class="relative mt-2 flex items-end justify-between gap-2">
            <div>
                <p class="text-sm text-white/70">{{ text }}</p>
                <Link :href="href" class="mt-5 inline-block rounded-full bg-[#d9623b] px-5 py-2 text-sm font-semibold active:scale-[0.98]">{{ action }}</Link>
            </div>
            <!-- ilustrasi gedung kos -->
            <svg viewBox="0 0 120 150" class="h-40 w-32 shrink-0" aria-hidden="true">
                <circle cx="60" cy="86" r="58" fill="#fff" opacity="0.06" />
                <path d="M18 48 60 18l42 30z" fill="#f4a27f" />
                <rect x="26" y="46" width="68" height="94" rx="6" fill="#d9623b" />
                <g fill="#fff3ec">
                    <rect x="36" y="58" width="18" height="18" rx="3" /><rect x="66" y="58" width="18" height="18" rx="3" />
                    <rect x="36" y="86" width="18" height="18" rx="3" />
                </g>
                <rect x="66" y="86" width="18" height="18" rx="3" fill="#ffd27d" />
                <rect x="49" y="114" width="22" height="26" rx="4" fill="#1c1917" />
                <circle cx="66" cy="128" r="2" fill="#ffd27d" />
                <rect x="10" y="138" width="100" height="6" rx="3" fill="#f4a27f" />
                <circle cx="16" cy="124" r="11" fill="#5f9e6e" /><rect x="14" y="130" width="4" height="10" fill="#8a5a44" />
            </svg>
        </div>
    </article>
</template>
