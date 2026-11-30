<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useKos } from '@/stores/kos'
import { useNotifications } from '@/stores/notifications'
import { api } from '@/services/api'
import WorkspaceHeader from '@/components/WorkspaceHeader.vue'

const route = useRoute()
const router = useRouter()
const kos = useKos()
const notif = useNotifications()
const error = ref('')
const ready = ref(false)

const base = computed(() => `/kos/${route.params.kosId}`)
const links = computed(() => {
  let items
  if (kos.isResident) {
    items = [['me', 'Dashboard'], ['residents', 'Penghuni kos'], ['chat', 'Obrolan'], ['announcements', 'Pengumuman']]
  } else {
    items = [
      ['dashboard', 'Dashboard'], ['rooms', 'Kamar'], ['tenants', 'Penghuni'], ['invoices', 'Tagihan'],
      ['payments', 'Pembayaran'], ['approvals', 'Persetujuan'], ['chat', 'Obrolan'], ['announcements', 'Pengumuman'],
    ]
    if (kos.isOwner) items.push(['members', 'Pengelola'], ['residents', 'Penghuni kos'], ['promotion', 'Promosi'])
  }
  return items.map(([path, label]) => {
    let count = 0
    if (path === 'chat') count = notif.chatUnread(kos.id)
    if (path === 'announcements') count = notif.typeUnread(kos.id, 'announcement')
    if (path === 'invoices') count = kos.summary?.pending_invoices || 0
    if (path === 'payments') count = kos.summary?.pending_payments || 0
    if (path === 'approvals') count = (kos.summary?.pending_requests || 0) + (kos.summary?.pending_adjustments || 0)
    return { to: `${base.value}/${path}`, label, count }
  })
})

async function boot() {
  ready.value = false
  error.value = ''
  try {
    await kos.open(Number(route.params.kosId))
    await kos.loadSummary()
    ready.value = true
    markCurrentPageRead()
    if (route.path.replace(/\/$/, '') === base.value) {
      router.replace(`${base.value}/${kos.isResident ? 'me' : 'dashboard'}`)
    }
  } catch (e) {
    if (e.status === 403 && e.message === 'kamu bukan anggota kos ini') {
      kos.reset()
      router.replace('/app')
      return
    }
    error.value = e.message
  }
}
watch(() => route.params.kosId, boot, { immediate: true })

watch(() => route.fullPath, () => {
  if (kos.isStaff) kos.loadSummary()
  if (!ready.value || Number(kos.id) !== Number(route.params.kosId)) return
  api.get(kos.url('')).catch((e) => {
    if (e.status === 403 && e.message === 'kamu bukan anggota kos ini') {
      kos.reset()
      router.replace('/app')
    } else {
      error.value = e.message
    }
  })
})

function markCurrentPageRead(path = route.path) {
  if (!kos.id) return
  const types = {
    payments: ['payment'],
    approvals: ['request', 'adjustment'],
    announcements: ['announcement'],
  }
  const page = path.split('/').pop()
  if (types[page]) {
    notif.markKosRead(kos.id, types[page]).catch((e) => { error.value = e.message })
  }
}
watch(() => route.path, (path) => markCurrentPageRead(path))

const refreshSummary = () => kos.loadSummary()
const onNotification = (event) => {
  const n = event.detail
  if (n?.kos_id === kos.id && ['payment', 'request', 'adjustment'].includes(n.type)) refreshSummary()
}
const onKosAccessRevoked = (event) => {
  if (Number(event.detail?.kosId) !== Number(kos.id)) return
  ready.value = false
  kos.reset()
  router.replace('/app')
}
window.addEventListener('kos:refresh-summary', refreshSummary)
window.addEventListener('kos:notification', onNotification)
window.addEventListener('kos:access-revoked', onKosAccessRevoked)
onBeforeUnmount(() => {
  window.removeEventListener('kos:refresh-summary', refreshSummary)
  window.removeEventListener('kos:notification', onNotification)
  window.removeEventListener('kos:access-revoked', onKosAccessRevoked)
})
</script>

<template>
  <div class="shell">
    <WorkspaceHeader
      :title="kos.kos?.name || 'KosKu'"
      :role="kos.role"
      :links="ready ? links : []"
      back-to="/app"
      back-label="← Kembali"
    />
    <div v-if="error" class="err">{{ error }}</div>
    <div v-if="kos.summaryError" class="err">{{ kos.summaryError }}</div>
    <RouterView v-if="ready" :key="route.params.kosId" />
  </div>
</template>
