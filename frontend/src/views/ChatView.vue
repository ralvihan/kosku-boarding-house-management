<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { useAuth } from '@/stores/auth'
import { useNotifications } from '@/stores/notifications'
import { hariLabel, jam, roleLabel } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'

const kos = useKos()
const auth = useAuth()
const notif = useNotifications()

const messages = ref([])
const text = ref('')
const error = ref('')
const loading = ref(true)
const sending = ref(false)
const hasMore = ref(false)
const loadingOlder = ref(false)
const box = ref(null)
const LIMIT = 50

const myId = computed(() => auth.user?.id)

// dikelompokkan per hari + pesan beruntun dari orang yang sama
const rows = computed(() => {
  const out = []
  let lastDay = ''
  let prev = null
  for (const m of messages.value) {
    const day = hariLabel(m.created_at)
    if (day !== lastDay) {
      out.push({ type: 'day', key: `d-${m.id}`, label: day })
      lastDay = day
      prev = null
    }
    out.push({ type: 'msg', key: m.id, m, mine: m.sender_id === myId.value, first: !prev || prev.sender_id !== m.sender_id })
    prev = m
  }
  return out
})

const nearBottom = () => {
  const el = box.value
  return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120
}
async function toBottom() {
  await nextTick()
  if (box.value) box.value.scrollTop = box.value.scrollHeight
}

function append(m) {
  if (messages.value.some((x) => x.id === m.id)) return false
  messages.value.push(m)
  return true
}

function chatErrorMessage(e) {
  if (e.status === 404) {
    return 'Endpoint obrolan tidak ditemukan. Restart backend dari folder backend agar route obrolan terbaru aktif.'
  }
  return e.message
}

async function loadFirst() {
  loading.value = true
  error.value = ''
  try {
    const list = await api.get(kos.url(`/chat?limit=${LIMIT}`))
    const merged = new Map([...list, ...messages.value].map((m) => [m.id, m]))
    messages.value = [...merged.values()].sort((a, b) => a.id - b.id)
    hasMore.value = list.length === LIMIT
    await toBottom()
    await notif.readChat(kos.id)
  } catch (e) {
    error.value = chatErrorMessage(e)
  } finally {
    loading.value = false
  }
}

async function loadOlder() {
  if (loadingOlder.value || !messages.value.length) return
  loadingOlder.value = true
  const el = box.value
  const prevHeight = el.scrollHeight
  try {
    const list = await api.get(kos.url(`/chat?limit=${LIMIT}&before_id=${messages.value[0].id}`))
    messages.value = [...list, ...messages.value]
    hasMore.value = list.length === LIMIT
    await nextTick()
    el.scrollTop = el.scrollHeight - prevHeight
  } catch (e) {
    error.value = e.message
  } finally {
    loadingOlder.value = false
  }
}

// ambil pesan yang terlewat saat koneksi live sempat putus
async function catchUp() {
  if (!messages.value.length) return
  try {
    const list = await api.get(kos.url(`/chat?after_id=${messages.value[messages.value.length - 1].id}&limit=100`))
    const stick = nearBottom()
    list.forEach(append)
    if (list.length && stick) toBottom()
  } catch (e) {
    error.value = chatErrorMessage(e)
  }
}

async function send() {
  const body = text.value.trim()
  if (!body || sending.value) return
  sending.value = true
  error.value = ''
  try {
    const m = await api.post(kos.url('/chat'), { body })
    text.value = ''
    append(m)
    await toBottom()
  } catch (e) {
    error.value = chatErrorMessage(e)
  } finally {
    sending.value = false
  }
}

function onKey(e) {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    send()
  }
}

let readTimer = null
const stopChat = notif.onChat((m) => {
  if (m.kos_id !== kos.id) return
  const stick = nearBottom() || m.sender_id === myId.value
  if (append(m) && stick) toBottom()
  if (m.sender_id !== myId.value && document.visibilityState === 'visible') {
    clearTimeout(readTimer)
    readTimer = setTimeout(() => notif.readChat(kos.id).catch((e) => { error.value = e.message }), 400)
  }
})
watch(() => notif.epoch, catchUp)

const onVisible = () => {
  if (document.visibilityState === 'visible') notif.readChat(kos.id).catch((e) => { error.value = e.message })
}
onMounted(() => {
  loadFirst()
  document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => {
  stopChat()
  clearTimeout(readTimer)
  document.removeEventListener('visibilitychange', onVisible)
})
</script>

<template>
  <section class="chat card">
    <header class="chat-head">
      <div>
        <div class="eyebrow">Obrolan live</div>
        <h2>{{ kos.kos?.name }}</h2>
      </div>
      <span class="chat-live" :class="{ on: notif.connected }" :title="notif.connected ? 'Terhubung' : 'Menyambungkan ulang...'">
        <i></i>{{ notif.connected ? 'Live' : 'Menyambung...' }}
      </span>
    </header>
    <p class="muted small chat-note">Hanya pemilik, pengelola, dan penghuni aktif kos ini yang bisa melihat dan ikut mengobrol. Riwayat tersimpan permanen.</p>

    <div v-if="error" class="err" style="margin-bottom: .5rem">{{ error }}</div>

    <div ref="box" class="chat-box">
      <p v-if="loading" class="chat-empty">Memuat obrolan...</p>
      <template v-else>
        <button v-if="hasMore" type="button" class="chat-more" :disabled="loadingOlder" @click="loadOlder">
          {{ loadingOlder ? 'Memuat...' : 'Muat pesan sebelumnya' }}
        </button>
        <p v-if="!messages.length" class="chat-empty">Belum ada obrolan. Sapa dulu yuk 👋</p>
        <template v-for="r in rows" :key="r.key">
          <div v-if="r.type === 'day'" class="chat-day"><span>{{ r.label }}</span></div>
          <div v-else class="chat-row" :class="{ mine: r.mine, first: r.first }">
            <div class="chat-bubble">
              <div v-if="r.first && !r.mine" class="chat-who">
                <UserIdentity :name="r.m.sender_name" :avatar-url="r.m.sender_avatar_url" :size="24" />
                <span v-if="r.m.sender_role" class="chat-role" :class="r.m.sender_role">{{ roleLabel[r.m.sender_role] }}</span>
              </div>
              <p class="chat-text">{{ r.m.body }}</p>
              <time class="chat-time">{{ jam(r.m.created_at) }}</time>
            </div>
          </div>
        </template>
      </template>
    </div>

    <form class="chat-form" @submit.prevent="send">
      <textarea v-model="text" rows="1" maxlength="2000" placeholder="Tulis pesan... (Enter kirim, Shift+Enter baris baru)" aria-label="Pesan" @keydown="onKey"></textarea>
      <button class="btn btn-primary btn-send" :disabled="sending || !text.trim()">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z" /><path d="M22 2 11 13" /></svg>
        <span>Kirim</span>
      </button>
    </form>
  </section>
</template>

<style scoped>
.chat { display: flex; flex-direction: column; height: min(780px, max(520px, calc(100dvh - 220px))); min-height: 520px; }
.chat-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.chat-head h2 { margin: 0; }
.chat-note { margin: 4px 0 10px; }
.chat-live { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; background: #f0ede9; color: #7a7570; font-size: .72rem; font-weight: 600; }
.chat-live i { width: 8px; height: 8px; border-radius: 50%; background: #b9b3ab; }
.chat-live.on { background: #e6f6ec; color: #1f8a4c; }
.chat-live.on i { background: #1f8a4c; animation: chat-pulse 2s infinite; }
@keyframes chat-pulse { 50% { opacity: .35; } }

.chat-box { display: flex; flex: 1; flex-direction: column; gap: 3px; min-height: 0; padding: 12px; overflow-y: auto; border: 1px solid #ece9e5; border-radius: 18px; background: #faf9f7; }
.chat-empty { margin: auto; color: #8a847d; font-size: .88rem; text-align: center; }
.chat-more { align-self: center; margin-bottom: 8px; padding: 6px 16px; border: 1px solid #e4e1dd; border-radius: 999px; background: #fff; color: #6b655f; font: inherit; font-size: .76rem; cursor: pointer; }
.chat-day { display: flex; justify-content: center; margin: 12px 0 6px; }
.chat-day span { padding: 3px 12px; border-radius: 999px; background: #ece9e5; color: #7a7570; font-size: .7rem; font-weight: 600; }

.chat-row { display: flex; }
.chat-row.first { margin-top: 8px; }
.chat-row.mine { justify-content: flex-end; }
.chat-bubble { position: relative; max-width: min(78%, 520px); padding: 8px 12px 6px; border-radius: 16px; background: #fff; box-shadow: 0 1px 2px rgba(29, 27, 25, .08); }
.chat-row.mine .chat-bubble { background: #d9623b; color: #fff; }
.chat-who { display: flex; align-items: center; gap: 6px; margin-bottom: 2px; font-size: .74rem; }
.chat-role { padding: 1px 8px; border-radius: 999px; background: #f0ede9; color: #6b655f; font-size: .64rem; font-weight: 700; }
.chat-role.owner { background: #fbe3d6; color: #b4472a; }
.chat-role.manager { background: #e3ecfb; color: #2a5db4; }
.chat-text { margin: 0; font-size: .9rem; line-height: 1.45; white-space: pre-wrap; overflow-wrap: anywhere; }
.chat-time { display: block; margin-top: 2px; font-size: .64rem; text-align: right; opacity: .6; }

.chat-form { display: flex; align-items: flex-end; gap: 10px; margin-top: 12px; }
.chat-form textarea { flex: 1; min-width: 0; max-height: 140px; resize: none; field-sizing: content; }
@media (max-width: 620px) {
  .chat { height: max(440px, calc(100dvh - 220px)); min-height: 440px; }
}
</style>
