<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/services/api'
import { useAuth } from '@/stores/auth'
import { useNotifications } from '@/stores/notifications'

const auth = useAuth()
const notif = useNotifications()
const route = useRoute()
const pendingApplications = ref(0)
const loadError = ref('')

async function loadPending() {
  if (!auth.user?.is_super_admin) {
    pendingApplications.value = 0
    return
  }
  try {
    const result = await api.get('/admin/kos-requests/count')
    pendingApplications.value = result.count
    loadError.value = ''
  } catch (e) {
    loadError.value = e.message
  }
}

function onNotification(event) {
  if (event.detail?.type === 'request') loadPending()
}

onMounted(() => {
  loadPending()
  window.addEventListener('kos:notification', onNotification)
  window.addEventListener('platform:requests-changed', loadPending)
})
watch(() => [notif.epoch, route.fullPath], loadPending)
onBeforeUnmount(() => {
  window.removeEventListener('kos:notification', onNotification)
  window.removeEventListener('platform:requests-changed', loadPending)
})
</script>

<template>
  <RouterLink
    v-if="auth.user?.is_super_admin"
    to="/admin"
    class="platform-admin-link"
    :title="loadError || `${pendingApplications} pengajuan menunggu`"
  >
    Admin platform
    <span v-if="pendingApplications" class="platform-admin-count">
      {{ pendingApplications > 99 ? '99+' : pendingApplications }}
    </span>
    <span v-else-if="loadError" class="platform-admin-error" aria-label="Jumlah pengajuan tidak bisa dimuat">!</span>
  </RouterLink>
</template>

<style scoped>
.platform-admin-link { display: inline-flex; align-items: center; gap: 7px; color: var(--ink); font-size: .78rem; font-weight: 650; text-decoration: none; white-space: nowrap; }
.platform-admin-link { min-height: 40px; padding: 0 14px; border: 1px solid var(--border); border-radius: 999px; background: #fff; transition: border-color .15s, background .15s, color .15s; }
.platform-admin-link:hover { border-color: var(--accent-soft); background: var(--accent-soft); color: var(--primary); }
.platform-admin-count { display: inline-grid; min-width: 20px; height: 20px; place-items: center; padding: 0 5px; border-radius: 999px; background: #e5393f; color: #fff; font-size: .66rem; font-weight: 700; line-height: 1; }
.platform-admin-error { display: inline-grid; width: 18px; height: 18px; place-items: center; border-radius: 50%; background: var(--warn-bg); color: var(--warn); font-size: .72rem; font-weight: 800; }
@media (max-width: 620px) {
  .platform-admin-link { gap: 4px; font-size: .7rem; }
}
</style>
