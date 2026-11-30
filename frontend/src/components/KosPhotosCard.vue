<script setup>
import { onMounted, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import FacilityPicker from './FacilityPicker.vue'

const MAX = 8
const kos = useKos()
const photos = ref([])
const facilities = ref([...(kos.kos?.facilities || [])])
const busy = ref(false)
const error = ref('')
const msg = ref('')
const input = ref(null)

async function load() {
  try {
    photos.value = await api.get(kos.url('/photos'))
  } catch (e) {
    error.value = e.message
  }
}

async function upload(e) {
  error.value = msg.value = ''
  const files = [...e.target.files]
  e.target.value = ''
  if (!files.length) return
  busy.value = true
  let ok = 0
  for (const file of files) {
    if (photos.value.length >= MAX) { error.value = `Maksimal ${MAX} foto.`; break }
    if (file.size > 5 * 1024 * 1024) { error.value = `${file.name}: ukuran maksimal 5 MB.`; continue }
    const form = new FormData()
    form.append('photo', file)
    try {
      photos.value.push(await api.upload(kos.url('/photos'), form))
      ok++
    } catch (err) {
      error.value = `${file.name}: ${err.message}`
    }
  }
  busy.value = false
  if (ok) msg.value = `${ok} foto ditambahkan.`
}

async function remove(p) {
  if (!window.confirm('Hapus foto kos ini?')) return
  error.value = msg.value = ''
  try {
    await api.delete(kos.url(`/photos/${p.id}`))
    photos.value = photos.value.filter((x) => x.id !== p.id)
  } catch (e) {
    error.value = e.message
  }
}

async function saveFacilities() {
  error.value = msg.value = ''
  try {
    await api.put(kos.url(''), { ...kos.kos, facilities: facilities.value })
    kos.kos.facilities = [...facilities.value]
    msg.value = 'Fasilitas tersimpan.'
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div class="card">
    <div class="row between">
      <div><div class="eyebrow">Tampilan publik</div><h2>Foto &amp; fasilitas kos</h2></div>
      <RouterLink v-if="kos.kos?.slug && kos.kos.status === 'verified'" :to="`/k/${kos.kos.slug}`" class="btn btn-sm">Lihat halaman kos ↗</RouterLink>
    </div>
    <p class="muted small">Foto pertama jadi sampul di kartu kos. Maksimal {{ MAX }} foto (JPG, PNG, atau WEBP, masing-masing sampai 5 MB).</p>
    <div v-if="error" class="err" style="margin-bottom: .75rem">{{ error }}</div>
    <div v-if="msg" class="ok" style="margin-bottom: .75rem">{{ msg }}</div>

    <div class="kp-grid">
      <figure v-for="(p, i) in photos" :key="p.id" class="kp-item">
        <img :src="p.url" alt="Foto kos" loading="lazy" />
        <span v-if="i === 0" class="kp-cover">Sampul</span>
        <button type="button" class="kp-del" title="Hapus foto" aria-label="Hapus foto" @click="remove(p)">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" /></svg>
        </button>
      </figure>
      <button v-if="photos.length < MAX" type="button" class="kp-add" :disabled="busy" @click="input.click()">
        <span>+</span>{{ busy ? 'Mengunggah...' : 'Tambah foto' }}
      </button>
    </div>
    <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden @change="upload" />

    <template v-if="kos.isOwner">
      <h3 style="margin-top: 1.4rem">Fasilitas</h3>
      <FacilityPicker v-model="facilities" />
      <button class="btn btn-primary" style="margin-top: .9rem" @click="saveFacilities">Simpan fasilitas</button>
    </template>
  </div>
</template>

<style scoped>
.kp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 12px; }
.kp-item { position: relative; aspect-ratio: 1; margin: 0; overflow: hidden; border-radius: 16px; background: #f0ede9; }
.kp-item img { display: block; width: 100%; height: 100%; object-fit: cover; }
.kp-cover { position: absolute; left: 8px; bottom: 8px; padding: 3px 10px; border-radius: 999px; background: #d9623b; color: #fff; font-size: .68rem; font-weight: 700; }
.kp-del { position: absolute; top: 8px; right: 8px; display: grid; width: 28px; height: 28px; place-items: center; padding: 0; border: 0; border-radius: 50%; background: rgba(0, 0, 0, .6); color: #fff; cursor: pointer; }
.kp-del svg { width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-linecap: round; stroke-linejoin: round; stroke-width: 1.8; }
.kp-del:hover { background: #e5393f; }
.kp-add { display: grid; aspect-ratio: 1; place-content: center; gap: 4px; border: 2px dashed #d4d0ca; border-radius: 16px; background: none; color: #7a7570; font: inherit; font-size: .8rem; cursor: pointer; }
.kp-add span { font-size: 1.6rem; line-height: 1; }
.kp-add:hover:not(:disabled) { border-color: #d9623b; color: #d9623b; }
</style>
