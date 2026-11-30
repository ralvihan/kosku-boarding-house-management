<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, openPrivateFile } from '@/services/api'
import { rupiah } from '@/services/format'
import WorkspaceHeader from '@/components/WorkspaceHeader.vue'
import DataTable from '@/components/DataTable.vue'
import PromotionAnalytics from '@/components/PromotionAnalytics.vue'

const route = useRoute()
const router = useRouter()
const adminTabs = ['requests', 'promotions', 'promotion-history', 'kos']
const requests = ref([])
const platformKos = ref([])
const promotions = ref([])
const promotionMetrics = ref(null)
const promotionSettings = ref({ price: 50000, duration_days: 30, payment_instructions: '' })
const notes = ref({})
const promotionNotes = ref({})
const error = ref('')
const message = ref('')
const loading = ref(false)
const kosLoading = ref(false)
const promotionsLoading = ref(false)
const settingsSaving = ref(false)
const activeTab = computed({
  get() {
    const tab = route.query.tab
    return typeof tab === 'string' && adminTabs.includes(tab) ? tab : 'requests'
  },
  set(tab) {
    if (!adminTabs.includes(tab) || tab === activeTab.value) return
    const query = { ...route.query }
    if (tab === 'requests') {
      delete query.tab
    } else {
      query.tab = tab
    }
    router.replace({ query })
  },
})
const promotionSearch = ref('')
const promotionPage = ref(1)
const promotionSelected = ref(null)
const promotionPageSize = 10
const filteredPromotions = computed(() => {
  const query = promotionSearch.value.trim().toLowerCase()
  return promotions.value.filter((item) =>
    item.status === 'pending' &&
    (!query || `${item.kos_name} ${item.owner_name} ${item.owner_email}`.toLowerCase().includes(query))
  )
})
const promotionPageCount = computed(() => Math.max(1, Math.ceil(filteredPromotions.value.length / promotionPageSize)))
const visiblePromotions = computed(() => filteredPromotions.value.slice((promotionPage.value - 1) * promotionPageSize, promotionPage.value * promotionPageSize))
watch(promotionPageCount, (count) => {
  if (promotionPage.value > count) promotionPage.value = count
})
const adminLinks = computed(() => [
  {
    label: 'Pengajuan',
    count: requests.value.length,
    active: activeTab.value === 'requests',
    onClick: () => { activeTab.value = 'requests' },
  },
  {
    label: 'Promosi',
    count: promotions.value.filter((item) => item.status === 'pending').length,
    active: activeTab.value === 'promotions',
    onClick: () => { activeTab.value = 'promotions' },
  },
  {
    label: 'Riwayat promosi',
    count: promotions.value.length,
    active: activeTab.value === 'promotion-history',
    onClick: () => { activeTab.value = 'promotion-history' },
  },
  {
    label: 'Daftar kos',
    active: activeTab.value === 'kos',
    onClick: () => { activeTab.value = 'kos' },
  },
])
const statusLabel = { draft: 'Draft', pending: 'Menunggu', verified: 'Terverifikasi', suspended: 'Ditangguhkan', rejected: 'Ditolak' }
const statusTone = { pending: 'warn', verified: 'good', suspended: 'bad', rejected: 'bad' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    requests.value = await api.get('/admin/kos-requests')
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

async function loadPlatformKos() {
  kosLoading.value = true
  try {
    platformKos.value = await api.get('/admin/kos')
  } catch (e) {
    error.value = e.message
  } finally {
    kosLoading.value = false
  }
}

async function loadPromotions() {
  promotionsLoading.value = true
  try {
    const [list, metrics] = await Promise.all([
      api.get('/admin/promotions'),
      api.get('/admin/promotion-metrics'),
    ])
    promotions.value = list
    promotionMetrics.value = metrics
  } catch (e) {
    error.value = e.message
  } finally {
    promotionsLoading.value = false
  }
}

async function loadPromotionSettings() {
  try {
    promotionSettings.value = await api.get('/admin/promotion-settings')
  } catch (e) {
    error.value = e.message
  }
}

async function savePromotionSettings() {
  error.value = message.value = ''
  settingsSaving.value = true
  try {
    await api.put('/admin/promotion-settings', {
      payment_instructions: promotionSettings.value.payment_instructions,
    })
    message.value = 'Instruksi pembayaran berhasil disimpan.'
  } catch (e) {
    error.value = e.message
  } finally {
    settingsSaving.value = false
  }
}

async function decide(request, approve) {
  error.value = ''
  message.value = ''
  try {
    await api.post(`/admin/kos-requests/${request.id}/decide`, {
      approve,
      note: notes.value[request.id] || '',
    })
    message.value = approve
      ? `${request.kos_name} disetujui. Pemohon sekarang menjadi pemilik kos.`
      : `Pengajuan ${request.kos_name} ditolak.`
    await Promise.all([load(), loadPlatformKos()])
    window.dispatchEvent(new Event('platform:requests-changed'))
  } catch (e) {
    error.value = e.message
  }
}

async function decidePromotion(promotion, approve) {
  error.value = ''
  message.value = ''
  try {
    await api.post(`/admin/promotions/${promotion.id}/decide`, {
      approve,
      note: promotionNotes.value[promotion.id] || '',
    })
    message.value = approve
      ? `${promotion.kos_name} disetujui dan akan tampil di Pilihan KosKu selama ${promotion.duration_days} hari.`
      : `Pengajuan promosi ${promotion.kos_name} ditolak.`
    await Promise.all([loadPromotions(), loadPlatformKos()])
    window.dispatchEvent(new Event('platform:requests-changed'))
  } catch (e) {
    error.value = e.message
  }
}

async function openPromotionProof(id) {
  error.value = ''
  try {
    await openPrivateFile(`/admin/promotions/${id}/proof`)
  } catch (e) {
    error.value = e.message
  }
}

onMounted(() => {
  load()
  loadPlatformKos()
  loadPromotions()
  loadPromotionSettings()
})
</script>

<template>
  <main class="admin-page">
    <WorkspaceHeader title="Admin platform" back-to="/app" back-label="← Kembali" :links="adminLinks" />
    <section class="admin-content">
      <div class="admin-intro"><div class="eyebrow">Kelola KosKu</div><p>Tinjau pengajuan, lihat data semua kos, dan pilih kos yang tampil sebagai rekomendasi KosKu.</p></div>
      <div v-if="error" class="err">{{ error }}</div>
      <div v-if="message" class="ok">{{ message }}</div>

      <template v-if="activeTab === 'requests'">
        <div v-if="loading && !requests.length" class="card muted">Memuat pengajuan...</div>
        <div v-else-if="!requests.length && !error" class="admin-empty"><span>✓</span><h2>Semua sudah ditinjau</h2><p>Pengajuan kos yang menunggu verifikasi akan muncul di sini.</p></div>
        <article v-for="request in requests" :key="request.id" class="admin-request card">
          <div class="admin-request-main"><div class="admin-request-icon">⌂</div><div><span class="badge warn">Menunggu verifikasi</span><h2>{{ request.kos_name }}</h2><p>{{ request.address }}, {{ request.city }}</p><p v-if="request.description">{{ request.description }}</p><div class="muted small">Jenis {{ request.gender_type }}<span v-if="request.contact_phone"> · {{ request.contact_phone }}</span><span v-if="request.latitude != null && request.longitude != null"> · Koordinat {{ request.latitude }}, {{ request.longitude }}</span></div><div class="muted small">Diajukan {{ request.applicant }} · <a :href="`mailto:${request.email}`">{{ request.email }}</a></div></div></div>
          <label>Catatan untuk pemohon <textarea v-model="notes[request.id]" maxlength="255" rows="2" placeholder="Opsional — alasan penolakan atau catatan verifikasi"></textarea></label>
          <div class="row admin-actions"><button class="btn btn-danger" @click="decide(request, false)">Tolak pengajuan</button><button class="btn btn-primary" @click="decide(request, true)">Setujui & jadikan pemilik</button></div>
        </article>
      </template>
      <template v-else-if="activeTab === 'promotions'">
        <PromotionAnalytics v-if="promotionMetrics" :metrics="promotionMetrics" scope="Keseluruhan KosKu" show-kos-count />
        <section class="card promotion-settings">
          <div class="eyebrow">Pembayaran manual</div>
          <h2>Instruksi transfer promosi</h2>
          <p class="muted small">Tarif tetap {{ rupiah(promotionSettings.price) }} untuk {{ promotionSettings.duration_days }} hari. Pemilik dapat mengirim bukti setelah instruksi ini disimpan.</p>
          <form class="stack" @submit.prevent="savePromotionSettings">
            <label><span>Instruksi pembayaran<span class="required-mark" aria-hidden="true">*</span></span>
              <textarea v-model="promotionSettings.payment_instructions" required maxlength="2000" rows="3" placeholder="Contoh: Transfer ke bank, nomor rekening, dan nama pemilik rekening"></textarea>
            </label>
            <div><button class="btn btn-primary" :disabled="settingsSaving">{{ settingsSaving ? 'Menyimpan...' : 'Simpan instruksi' }}</button></div>
          </form>
        </section>
        <section class="card">
          <div class="row between promotion-filter-bar">
            <input v-model="promotionSearch" type="search" placeholder="Cari nama kos, pemilik, atau email..." @input="promotionPage = 1" />
            <span class="badge">{{ filteredPromotions.length }} menunggu ditinjau</span>
          </div>
          <div v-if="promotionsLoading" class="muted">Memuat riwayat promosi...</div>
          <div v-else-if="!filteredPromotions.length" class="admin-empty"><span>✓</span><h2>Tidak ada promosi</h2><p>Pengajuan yang sesuai filter akan muncul di sini.</p></div>
          <article v-for="promotion in visiblePromotions" :key="promotion.id" class="admin-request card">
            <div class="admin-request-main"><div class="admin-request-icon">★</div><div>
              <span class="badge" :class="promotion.status === 'approved' ? 'good' : promotion.status === 'rejected' ? 'bad' : 'warn'">{{ promotion.status === 'approved' ? 'Diterima' : promotion.status === 'rejected' ? 'Ditolak' : 'Menunggu verifikasi' }}</span>
              <h2>{{ promotion.kos_name }}</h2><p>Diajukan {{ promotion.owner_name }} · <a :href="`mailto:${promotion.owner_email}`">{{ promotion.owner_email }}</a></p><div class="muted small">{{ rupiah(promotion.amount) }} · {{ promotion.duration_days }} hari · {{ promotion.created_at }}<span v-if="promotion.decided_at"> · Diputuskan {{ promotion.decided_at }}</span></div>
            </div></div>
            <div class="row"><button type="button" class="btn btn-sm" @click="openPromotionProof(promotion.id)">Lihat bukti transfer</button><button type="button" class="btn btn-sm" @click="promotionSelected = promotion">{{ promotion.status === 'approved' ? 'Lihat statistik' : 'Lihat detail' }}</button></div>
            <template v-if="promotion.status === 'pending'">
              <label>Catatan untuk pemilik <textarea v-model="promotionNotes[promotion.id]" maxlength="500" rows="2" placeholder="Opsional — alasan penolakan atau catatan verifikasi"></textarea></label>
              <div class="row admin-actions"><button class="btn btn-danger" @click="decidePromotion(promotion, false)">Tolak bukti</button><button class="btn btn-primary" @click="decidePromotion(promotion, true)">Setujui & aktifkan {{ promotion.duration_days }} hari</button></div>
            </template>
            <div v-else-if="promotion.note" class="muted small">Catatan admin: {{ promotion.note }}</div>
          </article>
          <div v-if="filteredPromotions.length" class="row between promotion-pagination"><span class="muted small">Halaman {{ promotionPage }} dari {{ promotionPageCount }}</span><div class="row">
            <button class="btn btn-sm pagination-icon-button" :disabled="promotionPage === 1" aria-label="Halaman sebelumnya" @click="promotionPage--"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>Kembali</button>
            <button class="btn btn-sm pagination-icon-button" :disabled="promotionPage >= promotionPageCount" aria-label="Halaman berikutnya" @click="promotionPage++">Berikutnya<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg></button>
          </div></div>
        </section>
        <section v-if="promotionSelected" class="card promotion-detail">
          <div class="row between"><div><div class="eyebrow">Detail promosi</div><h2>{{ promotionSelected.kos_name }}</h2></div><button class="btn btn-sm" @click="promotionSelected = null">Tutup</button></div>
          <div class="stat-grid promotion-admin-stats">
            <div class="card stat-card"><div class="muted small">Tayangan</div><div class="stat">{{ promotionSelected.status === 'approved' ? promotionSelected.views : 0 }}</div><div class="muted small">Hari ini {{ promotionSelected.status === 'approved' ? promotionSelected.today_views : 0 }}</div></div>
            <div class="card stat-card"><div class="muted small">Klik</div><div class="stat">{{ promotionSelected.status === 'approved' ? promotionSelected.clicks : 0 }}</div><div class="muted small">Hari ini {{ promotionSelected.status === 'approved' ? promotionSelected.today_clicks : 0 }}</div></div>
            <div class="card stat-card"><div class="muted small">Berakhir</div><div class="stat" style="font-size:1rem">{{ promotionSelected.status === 'approved' ? (promotionSelected.expires_at || '—') : '—' }}</div></div>
          </div>
        </section>
      </template>
      <template v-else-if="activeTab === 'promotion-history'">
        <PromotionAnalytics v-if="promotionMetrics" :metrics="promotionMetrics" scope="Keseluruhan KosKu" show-kos-count />
        <section class="card">
          <div class="eyebrow">Log pengajuan</div>
          <h2>Riwayat promosi</h2>
          <p class="muted small">Semua pengajuan promosi, termasuk yang masih menunggu, diterima, maupun ditolak.</p>
          <DataTable :items="promotions" search-placeholder="Cari nama kos, pemilik, email, status, atau tanggal..." :search-keys="['kos_name', 'owner_name', 'owner_email', 'status', 'created_at']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Diterima' }, { value: 'rejected', label: 'Ditolak' }]">
            <template #default="{ items: pageItems }">
              <div class="table-wrap">
                <table>
                  <thead><tr><th>Kos / pengaju</th><th>Diajukan</th><th>Biaya</th><th>Durasi</th><th>Status</th><th>Diputuskan</th><th>Tayangan</th><th>Klik</th><th>Detail</th></tr></thead>
                  <tbody>
                    <tr v-for="promotion in pageItems" :key="promotion.id">
                      <td><strong>{{ promotion.kos_name }}</strong><div class="muted small">{{ promotion.owner_name }} · {{ promotion.owner_email }}</div></td>
                      <td>{{ promotion.created_at }}</td>
                      <td>{{ rupiah(promotion.amount) }}</td><td>{{ promotion.duration_days }} hari</td>
                      <td><span class="badge" :class="promotion.status === 'approved' ? 'good' : promotion.status === 'rejected' ? 'bad' : 'warn'">{{ promotion.status === 'approved' ? 'Diterima' : promotion.status === 'rejected' ? 'Ditolak' : 'Menunggu' }}</span></td>
                      <td>{{ promotion.decided_at || '—' }}<div v-if="promotion.note" class="muted small">{{ promotion.note }}</div></td>
                      <td>{{ promotion.status === 'approved' ? promotion.views : 0 }}</td>
                      <td>{{ promotion.status === 'approved' ? promotion.clicks : 0 }}</td>
                      <td><button type="button" class="btn btn-sm" @click="promotionSelected = promotion">Lihat detail</button></td>
                    </tr>
                    <tr v-if="!pageItems.length"><td colspan="9" class="muted">Tidak ada pengajuan sesuai pencarian/filter.</td></tr>
                  </tbody>
                </table>
              </div>
            </template>
          </DataTable>
        </section>
        <section v-if="promotionSelected" class="card promotion-detail">
          <div class="row between"><div><div class="eyebrow">Detail promosi</div><h2>{{ promotionSelected.kos_name }} · {{ promotionSelected.owner_name }}</h2></div><button class="btn btn-sm" @click="promotionSelected = null">Tutup</button></div>
          <p class="muted small">Diajukan {{ promotionSelected.created_at }}<span v-if="promotionSelected.decided_at"> · Diputuskan {{ promotionSelected.decided_at }}</span><span v-if="promotionSelected.note"> · Catatan: {{ promotionSelected.note }}</span></p>
          <div class="stat-grid promotion-admin-stats">
            <div class="card stat-card"><div class="muted small">Tayangan</div><div class="stat">{{ promotionSelected.status === 'approved' ? promotionSelected.views : 0 }}</div><div class="muted small">Hari ini {{ promotionSelected.status === 'approved' ? promotionSelected.today_views : 0 }}</div></div>
            <div class="card stat-card"><div class="muted small">Klik</div><div class="stat">{{ promotionSelected.status === 'approved' ? promotionSelected.clicks : 0 }}</div><div class="muted small">Hari ini {{ promotionSelected.status === 'approved' ? promotionSelected.today_clicks : 0 }}</div></div>
            <div class="card stat-card"><div class="muted small">Berakhir</div><div class="stat" style="font-size:1rem">{{ promotionSelected.status === 'approved' ? (promotionSelected.expires_at || '—') : '—' }}</div></div>
          </div>
        </section>
      </template>
      <section v-else class="card platform-kos-list">
        <div class="row between">
          <div><h2>Semua kos terdaftar</h2><p class="muted small">Daftar ini mencakup semua kos KosKu. Kos pilihan hanya aktif jika pembayaran promosi disetujui.</p></div>
          <span v-if="kosLoading" class="muted small">Memuat...</span>
        </div>
        <DataTable :items="platformKos" search-placeholder="Cari nama kos, alamat, kota, atau kontak..." :search-keys="['name', 'address', 'district', 'city', 'contact_name', 'contact_email', 'contact_phone']" filter-key="status" :filters="[{ value: 'draft', label: 'Draft' }, { value: 'pending', label: 'Menunggu' }, { value: 'verified', label: 'Terverifikasi' }, { value: 'suspended', label: 'Ditangguhkan' }, { value: 'rejected', label: 'Ditolak' }]">
        <template #default="{ items: pageItems }">
        <div class="table-wrap">
          <table>
            <thead><tr><th>Nama kos</th><th>Alamat</th><th>Pemilik / pemohon</th><th>Kontak</th><th>Status</th><th>Ditampilkan</th><th>Pilihan KosKu</th></tr></thead>
            <tbody>
              <tr v-for="kos in pageItems" :key="kos.id">
                <td><strong>{{ kos.name }}</strong><div class="muted small">{{ kos.gender_type }} · {{ kos.created_at.slice(0, 10) }}</div></td>
                <td class="platform-address">{{ kos.address }}<small>{{ [kos.district, kos.city].filter(Boolean).join(', ') }}</small></td>
                <td>{{ kos.contact_name || '—' }}<div v-if="kos.contact_email" class="muted small">{{ kos.contact_email }}</div></td>
                <td>{{ kos.contact_phone || '—' }}<div v-if="kos.latitude != null && kos.longitude != null" class="muted small">{{ kos.latitude }}, {{ kos.longitude }}</div></td>
                <td><span class="badge" :class="statusTone[kos.status]">{{ statusLabel[kos.status] || kos.status }}</span></td>
                <td>{{ kos.is_listed ? 'Ya' : 'Tidak' }}</td>
                <td><span class="badge" :class="kos.is_featured ? 'good' : ''">{{ kos.is_featured ? 'Aktif' : 'Tidak' }}</span></td>
              </tr>
              <tr v-if="!pageItems.length && !kosLoading"><td colspan="7" class="muted">Tidak ada kos sesuai pencarian/filter.</td></tr>
            </tbody>
          </table>
        </div>
        </template>
        </DataTable>
      </section>
    </section>
  </main>
</template>
<style scoped>
.promotion-filter-bar { margin-bottom: 12px; }
.promotion-filter-bar input { max-width: 420px; }
.promotion-filter-bar select { max-width: 180px; }
.promotion-admin-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.promotion-pagination { margin-top: 12px; }
.pagination-icon-button { display: inline-flex; align-items: center; gap: 5px; }
.pagination-icon-button svg { width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.promotion-detail { margin-top: 14px; }
@media (max-width: 760px) { .promotion-admin-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
