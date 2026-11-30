<script setup>
import { onMounted, ref } from 'vue'
import { api, openProof } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, bulan } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'
import ReasonDialog from '@/components/ReasonDialog.vue'

const kos = useKos()
const payments = ref([])
const error = ref('')
const rejectionPayment = ref(null)
const rejectionDialogOpen = ref(false)

const statusLabel = { pending: 'Menunggu', confirmed: 'Terkonfirmasi', rejected: 'Ditolak' }
const tone = { pending: 'warn', confirmed: 'good', rejected: 'bad' }

async function load() {
  error.value = ''
  try {
    payments.value = await api.get(kos.url('/payments'))
  } catch (e) {
    error.value = e.message
  }
}

async function decide(p, confirm, note = '') {
  error.value = ''
  try {
    await api.post(kos.url(`/payments/${p.id}/${confirm ? 'confirm' : 'reject'}`), { note })
    await load()
    await kos.loadSummary()
  } catch (e) {
    error.value = e.message
  }
}

function askRejectPayment(payment) {
  rejectionPayment.value = payment
  rejectionDialogOpen.value = true
}

async function confirmRejectPayment(note) {
  const payment = rejectionPayment.value
  rejectionPayment.value = null
  if (payment) await decide(payment, false, note)
}

async function proof(p) {
  try {
    await openProof(kos.id, p.id)
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
  <div class="card">
    <h2>Pembayaran</h2>
    <p class="muted small">Pembayaran yang menunggu konfirmasi ditampilkan paling atas. Konfirmasi menyetujui transaksi ini; jika nominalnya belum menutup seluruh sisa, tagihan menjadi “Sebagian”, bukan “Lunas”. Cek kolom “Sudah dibayar” dan “Sisa” di halaman Tagihan.</p>
    <DataTable :items="payments" search-placeholder="Cari penghuni, kamar, periode, atau status pembayaran..." :search-keys="['created_at', 'room_number', 'resident_name', 'period', 'method', 'status']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu konfirmasi' }, { value: 'confirmed', label: 'Terkonfirmasi' }, { value: 'rejected', label: 'Ditolak' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tanggal</th><th>Kamar</th><th>Penghuni</th><th>Tagihan</th><th>Nominal</th><th>Metode</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <tr v-for="p in pageItems" :key="p.id">
            <td>{{ p.created_at.slice(0, 16) }}</td><td><strong>{{ p.room_number }}</strong></td><td><UserIdentity :name="p.resident_name" :avatar-url="p.resident_avatar_url" /></td>
            <td>{{ bulan(p.period) }}</td><td>{{ rupiah(p.amount) }}</td><td>{{ p.method === 'cash' ? 'Tunai' : 'Transfer' }}</td>
            <td><span class="badge" :class="tone[p.status]">{{ statusLabel[p.status] }}</span><div v-if="p.note" class="muted small">{{ p.note }}</div></td>
            <td class="row" style="flex-wrap: nowrap">
              <button v-if="p.has_proof" class="btn btn-sm" @click="proof(p)">Lihat bukti</button>
              <template v-if="p.status === 'pending'">
                <button class="btn btn-sm btn-primary" @click="decide(p, true)">Konfirmasi</button>
                <button class="btn btn-sm btn-danger" @click="askRejectPayment(p)">Tolak</button>
              </template>
            </td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="8" class="muted">Tidak ada pembayaran sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    <ReasonDialog v-model="rejectionDialogOpen" title="Tolak pembayaran" message="Catatan penolakan akan terlihat oleh penghuni." label="Alasan penolakan (opsional)" confirm-label="Tolak pembayaran" @confirm="confirmRejectPayment" />
    </template>
    </DataTable>
  </div>
</template>
