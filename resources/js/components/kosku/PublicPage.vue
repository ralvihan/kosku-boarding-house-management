<script setup lang="ts">
import PublicFooter from '@/components/kosku/PublicFooter.vue';
import PublicNavbar from '@/components/kosku/PublicNavbar.vue';

const links = [
    { to: '/about', label: 'Tentang' },
    { to: '/recommendations', label: 'Kos' },
    { to: '/how-it-works', label: 'Cara kerja' },
    { to: '/faq', label: 'FAQ' },
];
</script>

<template>
    <div class="publik min-h-svh bg-background text-foreground">
        <PublicNavbar :links="links" />
        <main class="mx-auto max-w-5xl pt-4">
            <slot />
        </main>
        <PublicFooter />
    </div>
</template>

<style scoped>
.publik {
    --background: #fff;
    --foreground: #1d1b19;
    --card: #fff;
    --muted: #f3f1ee;
    --muted-foreground: #7a7570;
    --border: #ece9e5;
    --primary: #d9623b;
    --primary-foreground: #fff;
    padding: 24px clamp(16px, 2.2vw, 34px) 32px;
}
</style>
