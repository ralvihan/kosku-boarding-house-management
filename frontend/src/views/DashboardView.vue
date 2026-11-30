<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, bulan } from '@/services/format'
import KosPhotosCard from '@/components/KosPhotosCard.vue'

const kos = useKos()
const s = ref(null)
const error = ref('')
const msg = ref('')
const locationMsg = ref('')
const locationForm = reactive({ latitude: '', longitude: '' })

const occupancy = computed(() => (s.value?.rooms_total ? Math.round((s.value.rooms_occupied / s.value.rooms_total) * 100) : 0))
const chartMax = computed(() => Math.max(1, ...(s.value?.monthly || []).flatMap((month) => [month.expected, month.collected])))
const chartHeight = (value) => `${Math.max(value ? 5 : 0, Math.round((value / chartMax.value) * 100))}%`
const chartValue = (value) => new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 }).format(value)
const month = new Date().toISOString().slice(0, 7)

async function load() {
  try {
    s.value = await api.get(kos.url('/summary'))
    locationForm.latitude = kos.kos?.latitude ?? ''
    locationForm.longitude = kos.kos?.longitude ?? ''
  } catch (e) {
    error.value = e.message
  }
}

async function saveLocation() {
  error.value = locationMsg.value = ''
  if (locationForm.latitude === '' || locationForm.longitude === '') {
    error.value = 'Isi latitude dan longitude lokasi kos.'
    return
  }
  try {
    const latitude = Number(locationForm.latitude)
    const longitude = Number(locationForm.longitude)
    await api.put(kos.url(''), {
      ...kos.kos,
      latitude,
      longitude,
    })
    kos.kos.latitude = latitude
    kos.kos.longitude = longitude
    locationMsg.value = 'Lokasi tersimpan dan rekomendasi jarak publik diperbarui.'
  } catch (e) {
    error.value = e.message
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
      locationForm.latitude = coords.latitude.toFixed(7)
      locationForm.longitude = coords.longitude.toFixed(7)
    },
    () => { error.value = 'Lokasi tidak tersedia. Isi koordinat kos secara manual.' },
    { timeout: 10000 },
  )
}

async function generate() {
  msg.value = error.value = ''
  try {
    const { created } = await api.post(kos.url('/billing/generate'), { period: month })
    msg.value = created ? `${created} tagihan baru dibuat untuk ${bulan(month)}.` : `Semua tagihan ${bulan(month)} sudah ada.`
    await load()
  } catch (e) {
    error.value = e.message
  }
}

onMounted(async () => {
  await load()
})
</script>

<template>
  <div v-if="error" class="err">{{ error }}</div>
  <div v-if="msg" class="ok" style="margin-bottom: 1rem">{{ msg }}</div>
  <template v-if="s">
    <div class="stat-grid dashboard-stat-grid">
      <div class="card stat-card stat-accent"><div class="muted small">Kamar terisi</div><div class="stat">{{ s.rooms_occupied }} / {{ s.rooms_total }}</div><div class="muted small">{{ occupancy }}% terisi</div></div>
      <div class="card stat-card"><div class="muted small">Tagihan {{ bulan(month) }}</div><div class="stat">{{ rupiah(s.expected_this_month) }}</div></div>
      <div class="card stat-card"><div class="muted small">Terkumpul bulan ini</div><div class="stat">{{ rupiah(s.collected_this_month) }}</div></div>
      <div class="card stat-card"><div class="muted small">Tagihan telat</div><div class="stat" :style="{ color: s.overdue_count ? 'var(--bad)' : '' }">{{ s.overdue_count }}</div></div>
    </div>

    <div v-if="kos.isOwner" class="card">
      <div class="row between"><div><div class="eyebrow">Lokasi publik</div><h2>Koordinat kos</h2></div><button class="btn btn-sm" @click="useLocation">Gunakan lokasi perangkat</button></div>
      <p class="muted small">Lengkapi titik lokasi agar kos masuk rekomendasi terdekat dari calon penghuni dan kampus. Pastikan perangkat berada di area kos sebelum mengambil lokasi otomatis.</p>
      <div v-if="locationMsg" class="ok" style="margin-bottom: .75rem">{{ locationMsg }}</div>
      <form class="form-grid" @submit.prevent="saveLocation">
        <label><span>Latitude<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="locationForm.latitude" type="number" step="any" min="-90" max="90" required /></label>
        <label><span>Longitude<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="locationForm.longitude" type="number" step="any" min="-180" max="180" required /></label>
        <button class="btn btn-primary">Simpan lokasi</button>
      </form>
    </div>

    <KosPhotosCard v-if="kos.isStaff" />

    <div class="dashboard-charts">
      <section class="card chart-card">
        <div class="row between"><div><div class="eyebrow">Arus kas</div><h2>Ringkasan 6 bulan</h2></div><div class="chart-legend"><span><i class="legend-expected"></i>Tagihan</span><span><i class="legend-collected"></i>Terkumpul</span></div></div>
        <div class="bar-chart" role="img" aria-label="Grafik tagihan dan pembayaran selama enam bulan terakhir">
          <div v-for="item in s.monthly" :key="item.period" class="bar-chart-month">
            <div class="bar-chart-values"><span>{{ chartValue(item.expected) }}</span><span>{{ chartValue(item.collected) }}</span></div>
            <div class="bar-pair"><div class="bar bar-expected" :style="{ height: chartHeight(item.expected) }" :title="`Tagihan: ${rupiah(item.expected)}`"></div><div class="bar bar-collected" :style="{ height: chartHeight(item.collected) }" :title="`Terkumpul: ${rupiah(item.collected)}`"></div></div>
            <span class="bar-chart-label">{{ new Date(`${item.period}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'short' }) }}</span>
          </div>
        </div>
      </section>
      <section class="card chart-card occupancy-card">
        <div class="eyebrow">Kapasitas kamar</div><h2>Tingkat hunian</h2>
        <div class="occupancy-chart" :style="{ '--occupancy': `${occupancy}%` }"><div><strong>{{ occupancy }}%</strong><small>terisi</small></div></div>
        <div class="occupancy-breakdown"><span><i class="legend-collected"></i>{{ s.rooms_occupied }} kamar terisi</span><span><i class="legend-empty"></i>{{ Math.max(0, s.rooms_total - s.rooms_occupied) }} kamar lainnya</span></div>
      </section>
    </div>

    <div class="card">
      <h2>Perlu tindakan</h2>
      <div class="stack">
        <div class="row between"><span>Pembayaran menunggu konfirmasi</span><RouterLink :to="`/kos/${kos.id}/payments`"><span class="badge" :class="{ warn: s.pending_payments }">{{ s.pending_payments }}</span></RouterLink></div>
        <div class="row between"><span>Pengajuan perpanjang / keluar</span><RouterLink :to="`/kos/${kos.id}/approvals`"><span class="badge" :class="{ warn: s.pending_requests }">{{ s.pending_requests }}</span></RouterLink></div>
        <div class="row between"><span>Pengajuan keringanan tagihan</span><RouterLink :to="`/kos/${kos.id}/approvals`"><span class="badge" :class="{ warn: s.pending_adjustments }">{{ s.pending_adjustments }}</span></RouterLink></div>
        <div class="row between"><span>Sewa berakhir dalam 30 hari</span><RouterLink :to="`/kos/${kos.id}/tenants`"><span class="badge" :class="{ warn: s.expiring_soon }">{{ s.expiring_soon }}</span></RouterLink></div>
      </div>
    </div>

    <div class="card">
      <h2>Tagihan bulanan</h2>
      <p class="muted small">Tagihan dibuat otomatis oleh server. Tombol ini hanya untuk memastikan {{ bulan(month) }} sudah lengkap; aman ditekan berulang kali.</p>
      <button class="btn" @click="generate">Buat tagihan {{ bulan(month) }}</button>
    </div>
  </template>
</template>

