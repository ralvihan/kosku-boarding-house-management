<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '@/services/api'
import { useNotifications } from '@/stores/notifications'
import { waktuRelatif } from '@/services/format'
import WorkspaceHeader from '@/components/WorkspaceHeader.vue'

const route = useRoute()
const router = useRouter()
const notif = useNotifications()
const expanded = ref(false)
const error = ref('')
const items = ref([])
const hasMore = ref(false)
const loadingMore = ref(false)
const backTo = computed(() => {
  const from = route.query.from
  return typeof from === 'string' && from.startsWith('/') && !from.startsWith('//') ? from : '/app'
})
const visibleItems = computed(() => expanded.value ? items.value : items.value.slice(0, 10))

async function loadPage(reset = false) {
  if (loadingMore.value) return
  loadingMore.value = true
  error.value = ''
  try {
    const cursor = reset ? null : items.value[items.value.length - 1]
    const params = new URLSearchParams({ limit: '10' })
    if (cursor) {
      params.set('before_created_at', cursor.created_at)
      params.set('before_id', cursor.id)
    }
    const d = await api.get(`/me/notifications?${params}`)
    items.value = reset ? d.items : [...items.value, ...d.items]
    hasMore.value = d.has_more
  } catch (e) {
    error.value = e.message
  } finally {
    loadingMore.value = false
  }
}

async function toggleExpanded() {
  if (!expanded.value) {
    expanded.value = true
    if (hasMore.value) await loadPage()
    return
  }
  if (hasMore.value) {
    await loadPage()
    return
  }
  expanded.value = false
}

async function openNotification(n) {
  error.value = ''
  try {
    await notif.markRead(n)
    if (n.link) await router.push(n.link)
  } catch (e) {
    error.value = e.message
  }
}

onMounted(async () => {
  try {
    await loadPage(true)
    await notif.load()
    await notif.markAll()
    items.value.forEach((n) => { n.is_read = true })
  } catch (e) {
    error.value = e.message
  }
})
</script>

<template>
  <div class="workspace-page">
    <WorkspaceHeader title="Notifikasi" :back-to="backTo" back-label="← Kembali" />
    <main class="notifications-content">
      <section class="card notifications-card">
        <div class="row between">
          <div>
            <div class="eyebrow">Aktivitas akun</div>
            <h1>Semua notifikasi</h1>
          </div>
          <span class="badge">{{ items.length }} dimuat</span>
        </div>
        <div v-if="error" class="err notification-error">{{ error }}</div>
        <p v-if="!items.length && !loadingMore" class="notifications-empty">Belum ada notifikasi.</p>
        <ul v-else class="notifications-list">
          <li v-for="n in visibleItems" :key="n.id">
            <button type="button" class="notification-row" :class="{ unread: !n.is_read }" @click="openNotification(n)">
              <span class="notification-type" :class="n.type">
                {{ n.type === 'chat' ? 'Obrolan' : n.type === 'announcement' ? 'Pengumuman' : n.type === 'payment' ? 'Pembayaran' : 'Persetujuan' }}
              </span>
              <span class="notification-copy">
                <strong>{{ n.title }}</strong>
                <span>{{ n.body }}</span>
                <small>{{ waktuRelatif(n.created_at) }}<template v-if="n.qty > 1"> · {{ n.qty }} kejadian</template></small>
              </span>
              <i v-if="!n.is_read" class="notification-dot" aria-label="Belum dibaca"></i>
            </button>
          </li>
        </ul>
        <button
          v-if="items.length > 10 || hasMore"
          type="button"
          class="btn notifications-expand"
          :disabled="loadingMore"
          @click="toggleExpanded"
        >
          {{ loadingMore ? 'Memuat...' : !expanded ? 'Tampilkan semua' : hasMore ? 'Muat 10 notifikasi lagi' : 'Tampilkan 10 saja' }}
        </button>
      </section>
    </main>
  </div>
</template>

<style scoped>
.notifications-content { width: min(1240px, 100%); margin: 0 auto; padding: 20px 0 48px; }
.notifications-card { padding: clamp(22px, 3vw, 36px); }
.notifications-card h1 { margin: 5px 0 0; font-size: 1.55rem; }
.notifications-list { display: grid; gap: 9px; margin: 16px 0 0; padding: 0; list-style: none; }
.notification-row { display: flex; width: 100%; align-items: center; gap: 12px; padding: 12px; border: 0; border-radius: 14px; background: #f8f7f5; color: var(--ink); text-align: left; cursor: pointer; }
.notification-row:hover { background: #f1efec; }
.notification-row.unread { background: #fdf1eb; }
.notification-type { flex: 0 0 100px; color: var(--primary); font-size: .73rem; font-weight: 700; }
.notification-type.chat { color: #b4472a; }
.notification-copy { display: grid; min-width: 0; flex: 1; gap: 3px; }
.notification-copy strong { font-size: .88rem; }
.notification-copy > span { overflow: hidden; color: #625d58; font-size: .8rem; text-overflow: ellipsis; white-space: nowrap; }
.notification-copy small { color: #928c85; font-size: .7rem; }
.notification-dot { width: 9px; height: 9px; flex: 0 0 auto; border-radius: 50%; background: #e5393f; }
.notifications-empty { padding: 48px 12px; color: var(--muted); text-align: center; }
.notification-error { margin-top: 16px; }
.notifications-expand { display: block; margin: 16px auto 0; }
@media (max-width: 560px) {
  .notification-row { align-items: flex-start; gap: 8px; padding: 11px; }
  .notification-type { flex-basis: 76px; font-size: .65rem; }
}
</style>
