import { defineStore } from 'pinia'
import { api, tokens } from '@/services/api'
import { useNotifications } from './notifications'

export const useAuth = defineStore('auth', {
  state: () => ({ user: null }),
  actions: {
    async init() {
      if (!tokens.access) return
      try {
        this.user = await api.get('/me')
        useNotifications().start()
      } catch {
        tokens.clear()
      }
    },
    async login(email, password) {
      const d = await api.post('/auth/login', { email, password })
      tokens.set(d.tokens)
      this.user = d.user
      useNotifications().start()
    },
    async register(payload) {
      const d = await api.post('/auth/register', payload)
      tokens.set(d.tokens)
      this.user = d.user
      useNotifications().start()
    },
    async updateProfile(payload) {
      this.user = await api.put('/me/profile', payload)
      return this.user
    },
    async updateAvatar(form) {
      const result = await api.upload('/me/avatar', form)
      this.user.avatar_url = result.avatar_url
      return result
    },
    async changePassword(payload) {
      await api.put('/me/password', payload)
    },
    async logout() {
      try {
        if (tokens.refresh) await api.post('/auth/logout', { refresh_token: tokens.refresh })
      } catch { /* abaikan */ }
      useNotifications().stop()
      tokens.clear()
      this.user = null
    },
  },
})

