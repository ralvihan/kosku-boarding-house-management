<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/services/api'
import { useAuth } from '@/stores/auth'
import { useNotifications } from '@/stores/notifications'
import { roleLabel } from '@/services/format'
import WorkspaceHeader from '@/components/WorkspaceHeader.vue'
import FacilityPicker from '@/components/FacilityPicker.vue'

const router = useRouter()
const auth = useAuth()
const notif = useNotifications()
const list = ref([])
const applications = ref([])
const error = ref('')
const message = ref('')
const emptyForm = () => ({
  name: '', description: '', address: '', city: '', district: '', gender_type: 'campur',
  contact_phone: '', latitude: '', longitude: '', rules: '', facilities: [],
})
const form = reactive(emptyForm())
const MAX_PHOTOS = 8
const photos = ref([]) // { file, url }
const photoInput = ref(null)
const submitting = ref(false)
const inviteCode = ref('')
const applicationStatus = { pending: 'Menunggu verifikasi', approved: 'Disetujui', rejected: 'Ditolak' }
const applicationTone = { pending: 'warn', approved: 'good', rejected: 'bad' }

async function load() {
  try {
    const [kos, requests] = await Promise.all([api.get('/me/kos'), api.get('/me/kos/requests')])
    list.value = await Promise.all(kos.map(async (k) => {
      if (k.alert_count !== undefined && k.alert_count !== null) return k

      const unreadMessages = notif.items
        .filter((n) => n.kos_id === Number(k.id) && !n.is_read && ['chat', 'announcement'].includes(n.type))
        .reduce((total, n) => total + n.qty, 0)
      if (k.role !== 'owner' && k.role !== 'manager') return { ...k, alert_count: unreadMessages }

      const summary = await api.get(`/kos/${k.id}/summary`)
      let pendingInvoices = summary.pending_invoices || 0
      if (summary.pending_invoices === undefined || summary.pending_invoices === null) {
        const [invoices, pendingPayments] = await Promise.all([
          api.get(`/kos/${k.id}/invoices`),
          api.get(`/kos/${k.id}/payments?status=pending`),
        ])
        const pendingInvoiceIDs = new Set(pendingPayments.map((payment) => Number(payment.invoice_id)))
        pendingInvoices = invoices.filter((invoice) =>
          invoice.remaining > 0 &&
          !invoice.has_pending_payment &&
          !pendingInvoiceIDs.has(Number(invoice.id)) &&
          (invoice.overdue || invoice.status === 'partial')
        ).length
      }
      return {
        ...k,
        alert_count: summary.pending_payments + pendingInvoices + summary.pending_requests + summary.pending_adjustments + unreadMessages,
      }
    }))
    applications.value = requests
  } catch (e) {
    error.value = e.message
  }
}

function pickPhotos(e) {
  error.value = ''
  for (const file of e.target.files) {
    if (photos.value.length >= MAX_PHOTOS) { error.value = `Maksimal ${MAX_PHOTOS} foto.`; break }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { error.value = `${file.name}: format harus JPG, PNG, atau WEBP.`; continue }
    if (file.size > 5 * 1024 * 1024) { error.value = `${file.name}: ukuran maksimal 5 MB.`; continue }
    photos.value.push({ file, url: URL.createObjectURL(file) })
  }
  e.target.value = ''
}

function dropPhoto(i) {
  URL.revokeObjectURL(photos.value[i].url)
  photos.value.splice(i, 1)
}

function resetPhotos() {
  photos.value.forEach((p) => URL.revokeObjectURL(p.url))
  photos.value = []
}

async function createKos() {
  error.value = ''
  message.value = ''
  const payload = { ...form, facilities: [...form.facilities] }
  const hasLatitude = payload.latitude !== ''
  const hasLongitude = payload.longitude !== ''
  if (hasLatitude !== hasLongitude) {
    error.value = 'Isi latitude dan longitude bersama-sama, atau kosongkan keduanya.'
    return
  }
  if (payload.latitude === '' || payload.longitude === '') {
    delete payload.latitude
    delete payload.longitude
  } else {
    payload.latitude = Number(payload.latitude)
    payload.longitude = Number(payload.longitude)
  }
  submitting.value = true
  try {
    const { id } = await api.post('/kos', payload)
    // foto diunggah satu-satu setelah kos tercatat; kegagalan satu foto tidak membatalkan pengajuan
    let failed = 0
    for (const p of photos.value) {
      const fd = new FormData()
      fd.append('photo', p.file)
      try { await api.upload(`/me/kos/${id}/photos`, fd) } catch { failed++ }
    }
    message.value = 'Pengajuan terkirim. Kos akan masuk daftar dan akses pemilik aktif setelah disetujui admin.'
      + (failed ? ` ${failed} foto gagal diunggah, tambahkan lagi dari dashboard kos setelah disetujui.` : '')
    Object.assign(form, emptyForm())
    resetPhotos()
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}

function useLocation() {
  error.value = ''
  if (!navigator.geolocation) {
    error.value = 'Browser tidak mendukung lokasi.'
    return
  }
  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      form.latitude = coords.latitude.toFixed(7)
      form.longitude = coords.longitude.toFixed(7)
    },
    () => { error.value = 'Lokasi tidak tersedia. Isi koordinat secara manual jika diperlukan.' },
    { timeout: 10000 },
  )
}

async function acceptInvite() {
  error.value = ''
  try {
    const { id } = await api.post('/invites/accept', { code: inviteCode.value })
    router.push(`/kos/${id}`)
  } catch (e) {
    error.value = e.message
  }
}

onMounted(async () => {
  try {
    await notif.load()
  } catch (e) {
    error.value = e.message
  }
  await load()
})
</script>

<template>
  <div class="workspace-page">
    <WorkspaceHeader title="KosKu" />
    <main class="workspace-content">
      <section class="workspace-welcome"><div><div class="eyebrow">Ruangmu di KosKu</div><h1>Halo, {{ auth.user?.name }} <span>✦</span></h1><p>Kelola kosmu atau temukan kos yang cocok untukmu.</p></div><RouterLink to="/" class="text-link">Jelajahi kos publik ↗</RouterLink></section>
      <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
      <div v-if="message" class="ok" style="margin-bottom: 1rem">{{ message }}</div>

      <section class="card workspace-card">
        <div class="row between"><div><div class="eyebrow">Dashboardmu</div><h2>Kos saya</h2></div><span class="badge">{{ list.length }} terhubung</span></div>
        <p v-if="!list.length" class="muted">Belum terhubung ke kos mana pun. Daftarkan kos atau gunakan kode undangan.</p>
        <div class="workspace-kos-list">
          <RouterLink v-for="k in list" :key="k.id" :to="`/kos/${k.id}`" class="workspace-kos-link">
            <span class="workspace-kos-icon">⌂</span><span class="workspace-kos-detail"><strong>{{ k.name }} <span v-if="k.alert_count > 0" class="kos-unread" :title="`${k.alert_count} hal perlu ditindaklanjuti`">{{ k.alert_count > 99 ? '99+' : k.alert_count }}</span></strong><small>{{ k.city }} · {{ k.status === 'verified' ? 'Aktif' : k.status }}</small></span><span class="badge">{{ roleLabel[k.role] }}</span><span class="kos-link-arrow">↗</span>
          </RouterLink>
        </div>
        <div v-if="applications.length" class="application-list">
          <h3>Pengajuan kos</h3>
          <div v-for="application in applications" :key="application.id" class="application-row">
            <span><strong>{{ application.kos_name }}</strong><small>{{ application.city }} <span v-if="application.review_note">· {{ application.review_note }}</span></small></span>
            <span class="badge" :class="applicationTone[application.status]">{{ applicationStatus[application.status] }}</span>
          </div>
        </div>
      </section>

      <div class="workspace-tools">
        <section class="card workspace-card">
          <div class="eyebrow">Mulai kelola</div><h2>Daftarkan kos baru</h2>
          <p class="muted small">Admin platform akan meninjau pengajuan. Akses pemilik dan penayangan publik aktif setelah disetujui.</p>
          <form class="stack" @submit.prevent="createKos">
            <label><span>Nama kos<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.name" required maxlength="150" /></label>
            <label>Deskripsi singkat <textarea v-model="form.description" maxlength="2000" rows="3" placeholder="Ceritakan keunggulan kosmu"></textarea></label>
            <div class="form-grid">
              <label><span>Alamat<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.address" required maxlength="255" /></label>
              <label><span>Kota<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.city" required maxlength="100" /></label>
              <label>Kecamatan <input v-model="form.district" maxlength="100" /></label>
              <label>Jenis kos<select v-model="form.gender_type"><option value="campur">Campur</option><option value="putra">Putra</option><option value="putri">Putri</option></select></label>
              <label>Nomor kontak <input v-model="form.contact_phone" maxlength="20" inputmode="tel" /></label>
            </div>
            <label>Peraturan kos <textarea v-model="form.rules" rows="3" placeholder="Mis. Jam malam 23.00. Tamu tidak boleh menginap."></textarea></label>
            <div class="stack">
              <strong>Fasilitas <span class="muted small">(tampil di halaman detail kos)</span></strong>
              <FacilityPicker v-model="form.facilities" />
            </div>
            <div class="stack">
              <strong>Foto kos <span class="muted small">(maks. {{ MAX_PHOTOS }}, foto pertama jadi sampul)</span></strong>
              <div class="photo-pick">
                <figure v-for="(p, i) in photos" :key="p.url" class="photo-pick-item">
                  <img :src="p.url" alt="Pratinjau foto kos" />
                  <span v-if="i === 0" class="photo-pick-cover">Sampul</span>
                  <button type="button" title="Hapus foto" aria-label="Hapus foto" @click="dropPhoto(i)">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" /></svg>
                  </button>
                </figure>
                <button v-if="photos.length < MAX_PHOTOS" type="button" class="photo-pick-add" @click="photoInput.click()"><span>+</span>Tambah foto</button>
              </div>
              <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden @change="pickPhotos" />
            </div>
            <div class="location-fields"><div class="row between"><strong>Lokasi peta <span class="muted small">(opsional)</span></strong><button type="button" class="btn btn-sm" @click="useLocation">Gunakan lokasi saya</button></div>
              <p class="muted small">Koordinat membantu calon penghuni menghitung jarak dari diri mereka dan kampus.</p>
              <div class="form-grid"><label>Latitude <input v-model="form.latitude" type="number" step="any" min="-90" max="90" /></label><label>Longitude <input v-model="form.longitude" type="number" step="any" min="-180" max="180" /></label></div>
            </div>
            <button class="btn btn-primary" :disabled="submitting">{{ submitting ? 'Mengirim...' : 'Kirim untuk ditinjau' }}</button>
          </form>
        </section>
        <section class="card workspace-card invite-card">
          <div class="eyebrow">Sudah diundang?</div><h2>Gabung ke kos</h2>
          <p class="muted small">Masukkan kode yang diberikan pemilik kos untuk bergabung sebagai pengelola.</p>
          <form class="stack" @submit.prevent="acceptInvite"><label><span>Kode undangan<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="inviteCode" required maxlength="32" style="text-transform: uppercase" /></label><button class="btn">Gabung ke kos</button></form>
          <div class="invite-note">Penghuni akan ditambahkan oleh pemilik kos saat proses sewa dibuat.</div>
        </section>
      </div>
    </main>
  </div>
</template>

<style scoped>
.photo-pick { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 10px; }
.photo-pick-item { position: relative; aspect-ratio: 1; margin: 0; overflow: hidden; border-radius: 14px; background: #f0ede9; }
.photo-pick-item img { display: block; width: 100%; height: 100%; object-fit: cover; }
.photo-pick-cover { position: absolute; left: 6px; bottom: 6px; padding: 2px 9px; border-radius: 999px; background: #d9623b; color: #fff; font-size: .65rem; font-weight: 700; }
.photo-pick-item button { position: absolute; top: 6px; right: 6px; display: grid; width: 26px; height: 26px; place-items: center; padding: 0; border: 0; border-radius: 50%; background: rgba(0, 0, 0, .6); color: #fff; cursor: pointer; }
.photo-pick-item button svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-linecap: round; stroke-linejoin: round; stroke-width: 1.8; }
.kos-unread { display: inline-grid; min-width: 19px; height: 19px; place-items: center; margin-left: 5px; padding: 0 5px; border-radius: 999px; background: #e5393f; color: #fff; font-size: .65rem; font-weight: 700; line-height: 1; vertical-align: middle; }
.photo-pick-add { display: grid; aspect-ratio: 1; place-content: center; gap: 2px; border: 2px dashed #d4d0ca; border-radius: 14px; background: none; color: #7a7570; font: inherit; font-size: .76rem; cursor: pointer; }
.photo-pick-add span { font-size: 1.5rem; line-height: 1; }
.photo-pick-add:hover { border-color: #d9623b; color: #d9623b; }
.workspace-page > :deep(.workspace-header) { width: calc(100% - 40px); max-width: 1200px; }
@media (max-width: 620px) {
  .workspace-page > :deep(.workspace-header) { width: 100%; max-width: none; }
}
</style>
