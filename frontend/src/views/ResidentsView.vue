<script setup>
import { onMounted, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import UserIdentity from '@/components/UserIdentity.vue'

const kos = useKos()
const residents = ref([])
const error = ref('')
const loading = ref(true)

async function load() {
  try {
    residents.value = await api.get(kos.url('/residents'))
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="resident-directory">
    <div class="directory-heading">
      <div>
        <div class="eyebrow">Komunitas kos</div>
        <h1>Penghuni kos</h1>
        <p class="muted">Hanya penghuni aktif di kos ini yang ditampilkan.</p>
      </div>
      <span class="badge">{{ residents.length }} penghuni terlihat</span>
    </div>
    <div v-if="error" class="err">{{ error }}</div>
    <div v-if="loading" class="card muted">Memuat daftar penghuni...</div>
    <div v-else-if="!residents.length" class="card muted">Belum ada penghuni aktif atau penghuni memilih menyembunyikan namanya.</div>
    <div v-else class="directory-grid">
      <article v-for="resident in residents" :key="`${resident.room_number}-${resident.name}`" class="directory-card">
        <span class="directory-avatar" aria-hidden="true">⌂</span>
        <span class="directory-info">
          <small>Kamar {{ resident.room_number }}</small>
          <UserIdentity :name="resident.name" :avatar-url="resident.avatar_url" :size="32" />
        </span>
        <span class="directory-dot" aria-label="Penghuni aktif"></span>
      </article>
    </div>
    <p v-if="kos.isResident" class="muted small directory-privacy-note">Nama penghuni ditampilkan dengan sensor. Penghuni bisa menyembunyikan namanya dari menu Sewa & tagihan.</p>
    <p v-else-if="kos.isOwner" class="muted small directory-privacy-note">Sebagai pemilik, kamu dapat melihat nama lengkap termasuk penghuni yang memilih untuk menyembunyikan diri.</p>
  </section>
</template>
