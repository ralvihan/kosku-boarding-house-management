<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import KosNav from '@/components/KosNav.vue';
import KosStatusNotice from '@/components/KosStatusNotice.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader />
            <KosNav />
            <KosStatusNotice />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
