<script setup lang="ts">
import { Bell, FileText, Megaphone, MessageCircle, Percent, Wallet } from '@lucide/vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';

defineProps<{ type: string; actor: { name: string; avatar_url: string | null } | null }>();

const ikon: Record<string, typeof Bell> = { chat: MessageCircle, announcement: Megaphone, payment: Wallet, request: FileText, adjustment: Percent };
</script>

<template>
    <Avatar v-if="actor" class="size-10 shrink-0">
        <AvatarImage v-if="actor.avatar_url" :src="actor.avatar_url" :alt="actor.name" class="object-cover" />
        <AvatarFallback class="rounded-full bg-[#d9623b] text-sm font-semibold text-white">{{ actor.name.charAt(0) }}</AvatarFallback>
    </Avatar>
    <span v-else class="grid size-10 shrink-0 place-items-center rounded-full bg-neutral-100 dark:bg-neutral-800">
        <component :is="ikon[type] ?? Bell" class="size-5 text-neutral-600 dark:text-neutral-300" />
    </span>
</template>
