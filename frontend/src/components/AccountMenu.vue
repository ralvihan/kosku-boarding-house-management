<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useKos } from '@/stores/kos'

const auth = useAuth()
const kos = useKos()
const router = useRouter()
const open = ref(false)
const root = ref(null)
const initials = computed(() => (auth.user?.name || 'A').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase())

function closeOnOutside(event) {
  if (!root.value?.contains(event.target)) open.value = false
}

function closeOnEscape(event) {
  if (event.key === 'Escape') open.value = false
}

async function logout() {
  await auth.logout()
  kos.reset()
  open.value = false
  await router.push('/login')
}

onMounted(() => {
  document.addEventListener('click', closeOnOutside)
  document.addEventListener('keydown', closeOnEscape)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', closeOnOutside)
  document.removeEventListener('keydown', closeOnEscape)
})
</script>

<template>
  <div ref="root" class="account-menu">
    <button
      type="button"
      class="account-trigger"
      :aria-expanded="open"
      aria-haspopup="menu"
      @click="open = !open"
    >
      <img v-if="auth.user?.avatar_url" class="account-avatar" :src="auth.user.avatar_url" alt="" />
      <span v-else class="account-avatar account-initials">{{ initials }}</span>
      <span class="account-name">{{ auth.user?.name }}</span>
      <svg class="account-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
      </svg>
    </button>
    <div v-if="open" class="account-dropdown" role="menu">
      <div class="account-dropdown-user">
        <strong>{{ auth.user?.name }}</strong>
        <small>{{ auth.user?.email }}</small>
      </div>
      <RouterLink to="/profile" role="menuitem" @click="open = false">Profil & pengaturan</RouterLink>
      <button type="button" role="menuitem" @click="logout">Keluar</button>
    </div>
  </div>
</template>

<style scoped>
.account-menu { position: relative; display: inline-flex; align-items: center; }
.account-trigger { display: inline-flex; min-width: 0; align-items: center; gap: 9px; padding: 5px 10px 5px 6px; border: 0; border-radius: 999px; background: #fff; color: var(--ink); }
.account-avatar { display: grid; width: 34px; height: 34px; flex: 0 0 auto; place-items: center; border-radius: 50%; object-fit: cover; }
.account-initials { background: var(--accent-soft); color: var(--primary); font-size: .75rem; font-weight: 800; }
.account-name { max-width: 150px; overflow: hidden; font-size: .82rem; font-weight: 650; text-overflow: ellipsis; white-space: nowrap; }
.account-chevron { width: 16px; height: 16px; flex: 0 0 auto; color: var(--muted); transition: transform .15s ease; }
.account-trigger[aria-expanded="true"] .account-chevron { transform: rotate(180deg); }
.account-dropdown { position: absolute; z-index: 20; top: calc(100% + 9px); right: 0; width: 230px; padding: 7px; border: 1px solid var(--border); border-radius: 16px; background: #fff; box-shadow: 0 14px 36px rgba(29, 27, 25, .14); }
.account-dropdown-user { display: grid; gap: 2px; padding: 10px 11px 12px; border-bottom: 1px solid var(--border); }
.account-dropdown-user strong { overflow: hidden; font-size: .82rem; text-overflow: ellipsis; white-space: nowrap; }
.account-dropdown-user small { overflow: hidden; color: var(--muted); font-size: .72rem; text-overflow: ellipsis; white-space: nowrap; }
.account-dropdown a, .account-dropdown button { display: block; width: 100%; padding: 10px 11px; border: 0; border-radius: 10px; background: transparent; color: var(--ink); font: inherit; font-size: .82rem; text-align: left; text-decoration: none; }
.account-dropdown a:hover, .account-dropdown button:hover { background: var(--field); }
@media (max-width: 620px) {
  .account-name { display: none; }
  .account-trigger { gap: 5px; padding-right: 6px; }
}
</style>
