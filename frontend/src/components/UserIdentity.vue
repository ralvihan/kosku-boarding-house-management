<script setup>
import { computed } from 'vue'

const props = defineProps({
  name: { type: String, default: 'Pengguna' },
  avatarUrl: { type: String, default: '' },
  size: { type: Number, default: 32 },
})

const initials = computed(() => props.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase())
</script>

<template>
  <span class="user-identity">
    <img v-if="avatarUrl" class="user-avatar" :style="{ '--avatar-size': `${size}px` }" :src="avatarUrl" alt="" />
    <span v-else class="user-avatar user-avatar-fallback" :style="{ '--avatar-size': `${size}px` }">{{ initials }}</span>
    <span class="user-name">{{ name }}</span>
  </span>
</template>

<style scoped>
.user-identity { display: inline-flex; min-width: 0; align-items: center; gap: 8px; vertical-align: middle; }
.user-avatar { display: block; width: var(--avatar-size); height: var(--avatar-size); flex: 0 0 auto; border-radius: 50%; object-fit: cover; }
.user-avatar-fallback { display: inline-grid; place-items: center; background: var(--accent-soft, #f8e9e3); color: var(--primary, #d9623b); font-size: .68rem; font-weight: 700; }
.user-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
</style>
