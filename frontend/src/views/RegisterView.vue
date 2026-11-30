<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'

const auth = useAuth()
const router = useRouter()
const form = reactive({ name: '', email: '', phone: '', password: '' })
const showPassword = ref(false)
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await auth.register({ ...form })
    router.push('/app')
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="center">
    <form class="card stack auth-card" @submit.prevent="submit">
      <h1>Daftar akun</h1>
      <div v-if="error" class="err">{{ error }}</div>
      <label><span>Nama<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.name" required maxlength="100" autocomplete="name" placeholder="Nama lengkap" /></label>
      <label><span>Email<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.email" type="email" required autocomplete="email" placeholder="nama@email.com" /></label>
      <label>No. HP (opsional) <input v-model="form.phone" maxlength="20" inputmode="tel" placeholder="08xxxxxxxxxx" /></label>
      <label><span>Password (min. 8 karakter)<span class="required-mark" aria-hidden="true">*</span></span>
        <span class="password-field">
          <input v-model="form.password" :type="showPassword ? 'text' : 'password'" required minlength="8" autocomplete="new-password" placeholder="Buat password" />
          <button type="button" class="password-toggle" :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'" :aria-pressed="showPassword" @click="showPassword = !showPassword">
            <svg v-if="showPassword" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9 7 9 7a15.7 15.7 0 0 1-3.1 3.8M6.2 6.2C3.9 7.8 3 12 3 12s3.5 7 9 7a10.7 10.7 0 0 0 4-.8" /></svg>
            <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12s3.5-7 9-7 9 7 9 7-3.5 7-9 7-9-7-9-7Z" /><circle cx="12" cy="12" r="2.5" /></svg>
          </button>
        </span>
      </label>
      <button class="btn btn-primary" :disabled="loading">{{ loading ? 'Memproses...' : 'Daftar' }}</button>
      <p class="muted small">Sudah punya akun? <RouterLink to="/login">Masuk</RouterLink></p>
    </form>
  </div>
</template>

<style scoped>
.password-field { position: relative; display: block; }
.password-field input { padding-right: 3rem; }
.password-toggle { position: absolute; top: 50%; right: 8px; display: grid; width: 34px; height: 34px; place-items: center; padding: 0; transform: translateY(-50%); border: 0; border-radius: 50%; background: transparent; color: var(--muted); }
.password-toggle:hover { background: var(--muted-bg); color: var(--ink); }
.password-toggle svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
</style>
