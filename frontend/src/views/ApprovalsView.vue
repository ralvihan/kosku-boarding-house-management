<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, tanggal, bulan } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'
import ReasonDialog from '@/components/ReasonDialog.vue'

const kos = useKos()
const requests = ref([])
const adjustments = ref([])
const error = ref('')
const price = reactive({}) // harga baru per pengajuan perpanjangan
const override = reactive({})
const rejectionRequest = ref(null)
const rejectionDialogOpen = ref(false)

const adjLabel = { extend: 'Tunda', reduce: 'Kurangi', waive: 'Putihkan' }

async function load() {
  try {
    ;[requests.value, adjustments.value] = await Promise.all([
      api.get(kos.url('/requests?status=pending')),
      api.get(kos.url('/adjustments?status=pending')),
    ])
  } catch (e) {
    error.value = e.message
  }
}

async function decideRequest(r, approve, note = '') {
  error.value = ''
  try {
    await api.post(kos.url(`/requests/${r.id}/decide`), {
      approve,
      note,
      proposed_price: approve && price[r.id] ? price[r.id] : null,
      override: !!override[r.id],
    })
    await load()
    await kos.loadSummary()
  } catch (e) {
    error.value = e.message
  }
}

function askRejectRequest(request) {
  rejectionRequest.value = request
  rejectionDialogOpen.value = true
}

async function confirmRejectRequest(note) {
  const request = rejectionRequest.value
  rejectionRequest.value = null
  if (request) await decideRequest(request, false, note)
}

async function decideAdjustment(a, approve) {
  error.value = ''
  try {
    await api.post(kos.url(`/adjustments/${a.id}/decide`), { approve })
    await load()
    await kos.loadSummary()
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>

  <div class="card">
    <h2>Pengajuan perpanjang / keluar</h2>
    <p v-if="!requests.length" class="muted">Tidak ada pengajuan.</p>
    <div class="stack">
      <div v-for="r in requests" :key="r.id" class="card" style="margin: 0">
        <div class="row between">
          <div>
            <strong>Kamar {{ r.room_number }} · <UserIdentity :name="r.resident_name" :avatar-url="r.resident_avatar_url" /></strong>
            <div>
              <span v-if="r.type === 'renew'">Minta perpanjang <strong>{{ r.requested_months }} bulan</strong></span>
              <span v-else>Minta keluar tanggal <strong>{{ tanggal(r.requested_end_date) }}</strong></span>
            </div>
          </div>
          <span class="badge warn">Menunggu</span>
        </div>
        <div class="form-grid" style="margin-top: .75rem">
          <label v-if="r.type === 'renew'">Harga baru (kosongkan = tetap) <input v-model.number="price[r.id]" type="number" min="1" /></label>
          <label v-if="r.type === 'renew'" class="row" style="flex-direction: row; gap: .4rem"><input v-model="override[r.id]" type="checkbox" style="width: auto" /> Setujui walau ada tagihan telat</label>
          <div class="row">
            <button class="btn btn-primary btn-sm" @click="decideRequest(r, true)">Setujui</button>
            <button class="btn btn-danger btn-sm" @click="askRejectRequest(r)">Tolak</button>
          </div>
        </div>
        <p v-if="r.type === 'checkout'" class="muted small" style="margin-bottom: 0">Setelah disetujui, tekan "Selesaikan" di menu Penghuni saat penghuni benar-benar keluar.</p>
      </div>
    </div>
  </div>
  <ReasonDialog v-model="rejectionDialogOpen" title="Tolak pengajuan" message="Kamu bisa memberi alasan agar penghuni memahami keputusan ini." label="Alasan penolakan (opsional)" confirm-label="Tolak pengajuan" @confirm="confirmRejectRequest" />

  <div class="card">
    <h2>Pengajuan keringanan tagihan</h2>
    <p v-if="!adjustments.length" class="muted">Tidak ada pengajuan.</p>
    <DataTable :items="adjustments" search-placeholder="Cari penghuni, kamar, periode, atau alasan pengajuan..." :search-keys="['room_number', 'resident_name', 'period', 'type', 'reason', 'requested_by']" filter-key="type" :filters="[{ value: 'extend', label: 'Tunda' }, { value: 'reduce', label: 'Kurangi' }, { value: 'waive', label: 'Putihkan' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Kamar</th><th>Penghuni</th><th>Tagihan</th><th>Jenis</th><th>Detail</th><th>Alasan</th><th>Diajukan</th><th></th></tr></thead>
        <tbody>
          <tr v-for="a in pageItems" :key="a.id">
            <td><strong>{{ a.room_number }}</strong></td><td><UserIdentity :name="a.resident_name" :avatar-url="a.resident_avatar_url" /></td><td>{{ bulan(a.period) }}</td>
            <td>{{ adjLabel[a.type] }}</td>
            <td><span v-if="a.type === 'extend'">sampai {{ tanggal(a.promised_date) }}</span><span v-else>{{ rupiah(a.amount) }}</span></td>
            <td style="white-space: normal">{{ a.reason }}</td><td><UserIdentity :name="a.requested_by" :avatar-url="a.requested_by_avatar_url" /></td>
            <td class="row" style="flex-wrap: nowrap">
              <template v-if="kos.isOwner">
                <button class="btn btn-primary btn-sm" @click="decideAdjustment(a, true)">Setujui</button>
                <button class="btn btn-danger btn-sm" @click="decideAdjustment(a, false)">Tolak</button>
              </template>
              <span v-else class="muted small">menunggu pemilik</span>
            </td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="8" class="muted">Tidak ada pengajuan sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>
