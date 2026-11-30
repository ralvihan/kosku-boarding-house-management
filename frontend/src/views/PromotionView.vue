<script setup>
import { onMounted, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah } from '@/services/format'
import DataTable from '@/components/DataTable.vue'
import PromotionAnalytics from '@/components/PromotionAnalytics.vue'

const kos = useKos()
const overview = ref(null)
const error = ref('')
const message = ref('')
const proofFile = ref(null)
const proofKey = ref(0)
const submitting = ref(false)
const selected = ref(null)

async function load() {
  error.value = ''
  try {
    overview.value = await api.get(kos.url('/promotion'))
  } catch (e) {
    error.value = e.message
  }
}

async function submit() {
  error.value = message.value = ''
  if (!proofFile.value) {
    error.value = 'Pilih bukti transfer terlebih dahulu.'
    return
  }
  const form = new FormData()
  form.append('proof', proofFile.value)
  submitting.value = true
  try {
    await api.upload(kos.url('/promotion'), form)
    message.value = 'Bukti pembayaran terkirim. Tunggu verifikasi admin platform.'
    proofFile.value = null
    proofKey.value++
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}

function dateLabel(value) {
  return value ? new Date(value.replace(' ', 'T')).toLocaleString('id-ID') : '—'
}

function selectItem(item) {
  selected.value = item
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err">{{ error }}</div>
  <div v-if="message" class="ok">{{ message }}</div>
  <template v-if="overview">
    <section class="card promotion-card">
      <div class="eyebrow">Pilihan KosKu</div>
      <h1>Promosi</h1>
      <p class="muted">Biaya {{ rupiah(overview.settings.price) }} untuk {{ overview.settings.duration_days }} hari.</p>
      <div v-if="overview.promotion?.is_active" class="ok">Promosi aktif sampai {{ dateLabel(overview.promotion.expires_at) }}.</div>
      <div v-else-if="overview.promotion?.status === 'pending'" class="badge warn">Menunggu verifikasi sejak {{ dateLabel(overview.promotion.created_at) }}</div>
      <template v-else>
        <div v-if="overview.promotion?.status === 'rejected'" class="err">Pengajuan ditolak{{ overview.promotion.note ? `: ${overview.promotion.note}` : '.' }}</div>
        <div v-if="overview.settings.payment_instructions" class="promotion-instructions">
          <strong>Instruksi pembayaran</strong>
          <p>{{ overview.settings.payment_instructions }}</p>
          <form class="form-grid" @submit.prevent="submit">
            <label><span>Bukti transfer<span class="required-mark" aria-hidden="true">*</span></span>
              <input :key="proofKey" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" required @change="proofFile = $event.target.files?.[0] || null" />
            </label>
            <button class="btn btn-primary" :disabled="submitting">{{ submitting ? 'Mengirim...' : 'Ajukan promosi' }}</button>
          </form>
        </div>
      </template>
    </section>

    <PromotionAnalytics :metrics="overview.metrics" :scope="`Statistik · ${kos.kos?.name || 'Kos ini'}`" />

    <div v-if="selected" class="stat-grid promotion-stats">
      <div class="card stat-card"><div class="muted small">Tayangan</div><div class="stat">{{ selected.status === 'approved' ? selected.views : 0 }}</div><div class="muted small">Hari ini {{ selected.status === 'approved' ? selected.today_views : 0 }}</div></div>
      <div class="card stat-card"><div class="muted small">Klik</div><div class="stat">{{ selected.status === 'approved' ? selected.clicks : 0 }}</div><div class="muted small">Hari ini {{ selected.status === 'approved' ? selected.today_clicks : 0 }}</div></div>
      <div class="card stat-card"><div class="muted small">Status</div><div class="stat">{{ selected.status === 'approved' ? 'Aktif' : selected.status === 'pending' ? 'Menunggu' : 'Ditolak' }}</div></div>
      <div class="card stat-card"><div class="muted small">Berakhir</div><div class="stat" style="font-size:1rem">{{ selected.status === 'approved' ? dateLabel(selected.expires_at) : '—' }}</div></div>
    </div>

    <section class="card">
      <div><div class="eyebrow">Riwayat pengajuan</div><h2>Promosi saya</h2></div>
      <DataTable :items="overview.history || []" search-placeholder="Cari status, nominal, atau tanggal pengajuan..." :search-keys="['status', 'amount', 'created_at']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Diterima' }, { value: 'rejected', label: 'Ditolak' }]">
      <template #default="{ items: pageItems }">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Tanggal</th><th>Nominal</th><th>Durasi</th><th>Status</th><th>Detail</th></tr></thead>
          <tbody>
            <tr v-for="item in pageItems" :key="item.id">
              <td>{{ dateLabel(item.created_at) }}</td><td>{{ rupiah(item.amount) }}</td><td>{{ item.duration_days }} hari</td>
              <td><span class="badge" :class="item.status === 'approved' ? 'good' : item.status === 'rejected' ? 'bad' : 'warn'">{{ item.status === 'approved' ? 'Diterima' : item.status === 'rejected' ? 'Ditolak' : 'Menunggu' }}</span></td>
              <td><button class="btn btn-sm" @click="selectItem(item)">Lihat statistik</button></td>
            </tr>
            <tr v-if="!pageItems.length"><td colspan="5" class="muted">Tidak ada riwayat sesuai pencarian/filter.</td></tr>
          </tbody>
        </table>
      </div>
      </template>
      </DataTable>
    </section>
  </template>
</template>

<style scoped>
.promotion-card h1 { margin-bottom: 6px; }
.promotion-card p { margin-top: 0; }
.promotion-instructions { margin-top: 14px; padding: 14px; border-radius: 14px; background: var(--muted-bg); }
.promotion-instructions p { white-space: pre-line; }
.promotion-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
@media (max-width: 760px) { .promotion-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
