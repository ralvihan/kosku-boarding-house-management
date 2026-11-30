import { defineStore } from 'pinia'
import { api, tokens } from '@/services/api'

// Koneksi realtime (SSE lewat fetch, supaya bisa kirim header Authorization).
// Variabel di luar store karena bukan state UI.
let controller = null
let retryTimer = null
let retries = 0
let running = false
const chatListeners = new Set()

export const useNotifications = defineStore('notifications', {
  state: () => ({
    items: [],
    unread: 0,
    unreadByKos: {},
    unreadByKosLoaded: false,
    connected: false,
    loadError: '',
    epoch: 0, // naik tiap (re)connect berhasil; ChatView memakainya untuk menarik pesan yang terlewat
  }),
  getters: {
    // jumlah chat belum dibaca di satu kos (untuk titik merah di tab "Obrolan")
    chatUnread: (s) => (kosId) =>
      s.items.filter((n) => n.type === 'chat' && !n.is_read && n.kos_id === Number(kosId)).reduce((a, n) => a + n.qty, 0),
    typeUnread: (s) => (kosId, type) =>
      s.items.filter((n) => n.type === type && !n.is_read && n.kos_id === Number(kosId)).reduce((a, n) => a + n.qty, 0),
    kosUnread: (s) => (kosId) => {
      const id = Number(kosId)
      if (s.unreadByKosLoaded) return s.unreadByKos[id] || 0
      return s.items
        .filter((n) => !n.is_read && Number(n.kos_id) === id)
        .reduce((total, n) => total + n.qty, 0)
    },
  },
  actions: {
    async load() {
      try {
        const d = await api.get('/me/notifications')
        this.items = d.items
        this.unread = d.unread
        this.unreadByKos = d.unread_by_kos || {}
        this.unreadByKosLoaded = Object.prototype.hasOwnProperty.call(d, 'unread_by_kos')
        this.loadError = ''
      } catch (e) {
        this.loadError = e.message
        throw e
      }
    },
    onChat(fn) {
      chatListeners.add(fn)
      return () => chatListeners.delete(fn)
    },
    handle(name, data) {
      if (name === 'unread') {
        const changed = this.unread !== data.unread
        this.unread = data.unread
        if (changed) this.load().catch(() => {})
      } else if (name === 'notification') {
        const n = data.notification
        this.items = [n, ...this.items.filter((x) => x.id !== n.id)].slice(0, 30)
        this.unread = data.unread
        this.load().catch(() => {})
        window.dispatchEvent(new CustomEvent('kos:notification', { detail: n }))
      } else if (name === 'chat') {
        chatListeners.forEach((fn) => fn(data.message))
      }
    },
    async markRead(n) {
      if (n.is_read) return
      await api.post(`/me/notifications/${n.id}/read`)
      n.is_read = true
      this.unread = Math.max(0, this.unread - n.qty)
      if (n.kos_id != null) {
        const key = Number(n.kos_id)
        this.unreadByKos[key] = Math.max(0, (this.unreadByKos[key] || 0) - n.qty)
      }
    },
    async markAll() {
      await api.post('/me/notifications-read-all')
      this.items.forEach((n) => { n.is_read = true })
      this.unread = 0
      this.unreadByKos = {}
    },
    async markKosRead(kosId, types) {
      await api.post(`/kos/${kosId}/notifications/read`, { types })
      this.items.forEach((n) => {
        if (n.kos_id === Number(kosId) && types.includes(n.type)) n.is_read = true
      })
      await this.load()
    },
    // dipanggil saat user membuka obrolan kos: tandai chat kos itu sudah dibaca
    async readChat(kosId) {
      await api.post(`/kos/${kosId}/chat/read`)
      this.items.forEach((n) => {
        if (n.type === 'chat' && n.kos_id === Number(kosId)) n.is_read = true
      })
      await this.load()
    },

    start() {
      if (running || !tokens.access) return
      running = true
      retries = 0
      this.load().catch(() => {})
      this.connect()
    },
    stop() {
      running = false
      clearTimeout(retryTimer)
      if (controller) controller.abort()
      controller = null
      this.items = []
      this.unread = 0
      this.unreadByKos = {}
      this.unreadByKosLoaded = false
      this.connected = false
      this.loadError = ''
    },

    async connect() {
      if (!running) return
      controller = new AbortController()
      const { signal } = controller
      try {
        // request ringan: kalau access token kadaluarsa, api.js otomatis me-refresh-nya dulu
        await api.get('/me')
        const res = await fetch('/api/me/stream', {
          headers: { Authorization: `Bearer ${tokens.access}`, Accept: 'text/event-stream' },
          signal,
        })
        if (!res.ok || !res.body) throw new Error('stream gagal')
        this.connected = true
        retries = 0
        this.epoch++
        this.load().catch(() => {})

        const reader = res.body.getReader()
        const dec = new TextDecoder()
        let buf = ''
        for (;;) {
          const { value, done } = await reader.read()
          if (done) break
          buf += dec.decode(value, { stream: true })
          let i
          while ((i = buf.indexOf('\n\n')) >= 0) {
            this.parse(buf.slice(0, i))
            buf = buf.slice(i + 2)
          }
        }
      } catch (e) {
        if (e && e.name === 'AbortError') return
      }
      this.connected = false
      if (!running) return
      retries++
      retryTimer = setTimeout(() => this.connect(), Math.min(500 * 2 ** (retries - 1), 30000))
    },
    parse(block) {
      let name = 'message'
      let data = ''
      for (const line of block.split('\n')) {
        if (line.startsWith('event:')) name = line.slice(6).trim()
        else if (line.startsWith('data:')) data += line.slice(5).trim()
      }
      if (!data) return
      try { this.handle(name, JSON.parse(data)) } catch { /* abaikan event rusak */ }
    },
  },
})
