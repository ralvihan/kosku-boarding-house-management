<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useNotifications } from '@/stores/notifications'
import { waktuRelatif } from '@/services/format'

const notif = useNotifications()
const router = useRouter()
const route = useRoute()
const open = ref(false)
const error = ref('')
const btn = ref(null)
const panelStyle = ref({})

function place() {
  const r = btn.value?.getBoundingClientRect()
  if (!r) return
  const width = Math.min(360, window.innerWidth - 24)
  const left = Math.min(Math.max(12, r.right - width), window.innerWidth - width - 12)
  panelStyle.value = { top: `${r.bottom + 10}px`, left: `${left}px`, width: `${width}px` }
}

async function toggle() {
  open.value = !open.value
  if (open.value) {
    await nextTick()
    place()
  }
}

async function go(n) {
  open.value = false
  error.value = ''
  try {
    await notif.markRead(n)
  } catch (e) {
    error.value = e.message
    return
  }
  if (n.link) router.push(n.link)
}

async function markAll() {
  error.value = ''
  try {
    await notif.markAll()
  } catch (e) {
    error.value = e.message
  }
}

function viewAll() {
  open.value = false
  router.push({ path: '/notifications', query: { from: route.fullPath } })
}

const onDoc = (e) => {
  if (!open.value) return
  if (btn.value?.contains(e.target) || e.target.closest?.('.nb-panel')) return
  open.value = false
}
const onKey = (e) => { if (e.key === 'Escape') open.value = false }

onMounted(() => {
  document.addEventListener('mousedown', onDoc)
  document.addEventListener('keydown', onKey)
  window.addEventListener('resize', place)
})
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDoc)
  document.removeEventListener('keydown', onKey)
  window.removeEventListener('resize', place)
})
</script>

<template>
  <button ref="btn" type="button" class="nb" :class="{ on: open }" aria-label="Notifikasi" :aria-expanded="open" @click="toggle">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" /><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
    </svg>
    <span v-if="notif.unread > 0" class="nb-badge">{{ notif.unread > 99 ? '99+' : notif.unread }}</span>
  </button>

  <Teleport to="body">
    <div v-if="open" class="nb-panel" :style="panelStyle" role="dialog" aria-label="Daftar notifikasi">
      <div class="nb-head">
        <strong>Notifikasi</strong>
        <button v-if="notif.unread > 0" type="button" class="nb-link" @click="markAll">Tandai semua dibaca</button>
      </div>
      <p v-if="error" class="nb-error">{{ error }}</p>
      <p v-if="notif.loadError" class="nb-error">{{ notif.loadError }}</p>
      <p v-if="!notif.items.length" class="nb-empty">Belum ada notifikasi.</p>
      <ul v-else class="nb-list">
        <li v-for="n in notif.items.slice(0, 10)" :key="n.id">
          <button type="button" class="nb-item" :class="{ unread: !n.is_read }" @click="go(n)">
            <span class="nb-ico" :class="n.type" aria-hidden="true">
              <svg v-if="n.type === 'chat'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /></svg>
              <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3z" /><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6" /></svg>
            </span>
            <span class="nb-text">
              <span class="nb-title">{{ n.title }}</span>
              <span class="nb-body">{{ n.body }}</span>
              <span class="nb-time">{{ waktuRelatif(n.created_at) }}<template v-if="n.qty > 1"> · {{ n.qty }} pesan baru</template></span>
            </span>
            <i v-if="!n.is_read" class="nb-dot" aria-label="belum dibaca"></i>
          </button>
        </li>
      </ul>
      <button type="button" class="nb-all" @click="viewAll">Lihat semua notifikasi</button>
    </div>
  </Teleport>
</template>

<style scoped>
.nb { position: relative; display: inline-grid; flex-shrink: 0; width: 42px; height: 42px; place-items: center; padding: 0; border: 1px solid #e4e1dd; border-radius: 50%; background: #fff; color: #1d1b19; cursor: pointer; transition: background .15s, border-color .15s; }
.nb:hover, .nb.on { background: #f6f5f3; border-color: #d4d0ca; }
.nb-badge { position: absolute; top: -5px; right: -5px; min-width: 20px; height: 20px; padding: 0 5px; box-sizing: border-box; border: 2px solid #fff; border-radius: 999px; background: #e5393f; color: #fff; font: 700 .66rem/16px system-ui, sans-serif; text-align: center; }

.nb-panel { position: fixed; z-index: 1000; max-height: min(520px, 70vh); display: flex; flex-direction: column; overflow: hidden; border: 1px solid #ece9e5; border-radius: 20px; background: #fff; color: #1d1b19; box-shadow: 0 18px 50px rgba(20, 16, 12, .18); font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; }
.nb-head { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border-bottom: 1px solid #f0ede9; font-size: .9rem; }
.nb-error { margin: 8px 12px 0; padding: 7px 10px; border-radius: 10px; background: #fde7e4; color: #c23b3b; font-size: .74rem; }
.nb-link { padding: 0; border: 0; background: none; color: #d9623b; font: inherit; font-size: .76rem; font-weight: 600; cursor: pointer; }
.nb-empty { margin: 0; padding: 36px 18px; color: #7a7570; font-size: .85rem; text-align: center; }
.nb-list { margin: 0; padding: 6px; overflow-y: auto; list-style: none; }
.nb-all { flex-shrink: 0; padding: 11px; border: 0; border-top: 1px solid #f0ede9; background: #fff; color: #d9623b; font: inherit; font-size: .78rem; font-weight: 700; cursor: pointer; }
.nb-all:hover { background: #fdf3ee; }
.nb-item { display: flex; width: 100%; align-items: flex-start; gap: 12px; padding: 10px; border: 0; border-radius: 14px; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.nb-item:hover { background: #f6f5f3; }
.nb-item.unread { background: #fdf3ee; }
.nb-item.unread:hover { background: #fbe9e0; }
.nb-ico { display: grid; flex-shrink: 0; width: 34px; height: 34px; place-items: center; border-radius: 50%; background: #f0ede9; color: #6b655f; }
.nb-ico.chat { background: #fbe3d6; color: #d9623b; }
.nb-text { display: grid; min-width: 0; flex: 1; gap: 2px; }
.nb-title { font-size: .8rem; font-weight: 700; }
.nb-body { overflow: hidden; color: #4a4642; font-size: .78rem; text-overflow: ellipsis; white-space: nowrap; }
.nb-time { color: #9a948d; font-size: .7rem; }
.nb-dot { flex-shrink: 0; width: 8px; height: 8px; margin-top: 6px; border-radius: 50%; background: #e5393f; }
</style>
