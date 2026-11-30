<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, tanggal, hariIni } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'

const kos = useKos()
const tenancies = ref([])
const rooms = ref([])
const error = ref('')
const msg = ref('')
const ending = ref(null)
const depositChoice = ref('refunded')

const form = reactive({
  room_id: '', resident_email: '', start_date: hariIni(), lease_type: 'monthly',
  months: 6, due_day: 5, monthly_price: null, deposit_amount: 0,
})

const freeRooms = computed(() => rooms.value.filter((r) => r.status === 'available'))

async function load() {
  try {
    ;[tenancies.value, rooms.value] = await Promise.all([api.get(kos.url('/tenancies')), api.get(kos.url('/rooms'))])
  } catch (e) {
    error.value = e.message
  }
}

async function add() {
  error.value = msg.value = ''
  try {
    await api.post(kos.url('/tenancies'), {
      room_id: form.room_id,
      resident_email: form.resident_email,
      start_date: form.start_date,
      lease_type: form.lease_type,
      months: form.lease_type === 'fixed' ? form.months : 0,
      due_day: form.due_day,
      monthly_price: form.monthly_price || null,
      deposit_amount: form.deposit_amount || 0,
    })
    msg.value = 'Penghuni berhasil didaftarkan, tagihan pertama sudah dibuat.'
    Object.assign(form, { room_id: '', resident_email: '', monthly_price: null, deposit_amount: 0 })
    await load()
  } catch (e) {
    error.value = e.message
  }
}

async function finish() {
  error.value = msg.value = ''
  try {
    const { outstanding_invoices, access_revoked } = await api.post(kos.url(`/tenancies/${ending.value.id}/end`), {
      deposit_status: ending.value.deposit_amount > 0 ? depositChoice.value : '',
    })
    msg.value = access_revoked
      ? 'Sewa diselesaikan dan akses penghuni ke kos dicabut. Kamar kembali kosong.'
      : 'Sewa kamar ini diselesaikan dan kamar kembali kosong. Akun tetap aktif karena masih ada sewa aktif lain di kos ini.'
    if (outstanding_invoices) msg.value += ` Masih ada ${outstanding_invoices} tagihan belum lunas, cek menu Tagihan.`
    ending.value = null
    await load()
  } catch (e) {
    error.value = e.message
  }
}

async function revokeAccess(tenancy) {
  if (!window.confirm(`Cabut akses ${tenancy.resident_name} ke kos ini? Riwayat sewa dan tagihan tetap tersimpan.`)) return
  error.value = msg.value = ''
  try {
    await api.delete(kos.url(`/tenancies/${tenancy.id}/access`))
    msg.value = `Akses ${tenancy.resident_name} ke kos sudah dicabut. Riwayat sewa dan tagihannya tetap tersimpan.`
    await load()
  } catch (e) {
    error.value = e.message
  }
}

function leaseInfo(t) {
  if (t.lease_type === 'monthly') return 'Bulanan'
  const d = t.days_left
  return `Berjangka · ${tanggal(t.end_date)}` + (d !== null ? (d < 0 ? ` (lewat ${-d} hari)` : ` (${d} hari lagi)`) : '')
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
  <div v-if="msg" class="ok" style="margin-bottom: 1rem">{{ msg }}</div>

  <div class="card">
    <h2>Daftarkan penghuni baru</h2>
    <p class="muted small">Penghuni harus sudah punya akun KosKu. Masukkan email akunnya.</p>
    <p v-if="!freeRooms.length" class="muted">Tidak ada kamar kosong.</p>
    <form v-else class="form-grid" @submit.prevent="add">
      <label><span>Kamar<span class="required-mark" aria-hidden="true">*</span></span>
        <select v-model="form.room_id" required>
          <option value="" disabled>Pilih kamar</option>
          <option v-for="r in freeRooms" :key="r.id" :value="r.id">{{ r.number }} · {{ r.type_name }}</option>
        </select>
      </label>
      <label><span>Email penghuni<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.resident_email" type="email" required /></label>
      <label><span>Tanggal masuk<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.start_date" type="date" required /></label>
      <label><span>Jenis sewa<span class="required-mark" aria-hidden="true">*</span></span>
        <select v-model="form.lease_type"><option value="monthly">Bulanan (lanjut otomatis)</option><option value="fixed">Kontrak berjangka</option></select>
      </label>
      <label v-if="form.lease_type === 'fixed'"><span>Durasi (bulan)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="form.months" type="number" min="1" max="60" required /></label>
      <label><span>Jatuh tempo tiap tanggal<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="form.due_day" type="number" min="1" max="28" required /></label>
      <label>Harga khusus (kosongkan = harga tipe) <input v-model.number="form.monthly_price" type="number" min="1" /></label>
      <label>Deposit (Rp) <input v-model.number="form.deposit_amount" type="number" min="0" /></label>
      <button class="btn btn-primary">Daftarkan</button>
    </form>
  </div>

  <div v-if="ending" class="card">
    <h3>Akhiri sewa dan keluarkan penghuni kamar {{ ending.room_number }} · <UserIdentity :name="ending.resident_name" :avatar-url="ending.resident_avatar_url" /></h3>
    <p class="muted small">Riwayat tagihan tetap tersimpan. Akses penghuni ke kos dicabut jika tidak ada sewa aktif lain.</p>
    <div class="form-grid">
      <label v-if="ending.deposit_amount > 0">Deposit {{ rupiah(ending.deposit_amount) }}
        <select v-model="depositChoice"><option value="refunded">Dikembalikan ke penghuni</option><option value="forfeited">Hangus</option></select>
      </label>
      <div class="row"><button class="btn btn-danger" @click="finish">Akhiri sewa & keluarkan</button><button class="btn" @click="ending = null">Batal</button></div>
    </div>
  </div>

  <div class="card">
    <h2>Penghuni</h2>
    <DataTable :items="tenancies" search-placeholder="Cari nama/email penghuni, kamar, atau status sewa..." :search-keys="['room_number', 'resident_name', 'resident_email', 'status', 'lease_type']" filter-key="status" initial-filter="active" :filters="[{ value: 'active', label: 'Aktif' }, { value: 'ended', label: 'Berakhir' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Kamar</th><th>Penghuni</th><th>Masuk</th><th>Sewa</th><th>Harga</th><th>Jatuh tempo</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <tr v-for="t in pageItems" :key="t.id">
            <td><strong>{{ t.room_number }}</strong></td>
            <td><UserIdentity :name="t.resident_name" :avatar-url="t.resident_avatar_url" /><div class="muted small">{{ t.resident_email }}</div></td>
            <td>{{ tanggal(t.start_date) }}</td>
            <td><span :class="{ 'badge warn': t.lease_type === 'fixed' && t.days_left !== null && t.days_left <= 30 && t.status === 'active' }">{{ leaseInfo(t) }}</span></td>
            <td>{{ rupiah(t.monthly_price) }}</td>
            <td>tgl {{ t.due_day }}</td>
            <td><span class="badge" :class="{ good: t.status === 'active' }">{{ t.status === 'active' ? 'Aktif' : 'Berakhir' }}</span></td>
            <td><button v-if="t.status === 'active'" class="btn btn-sm" @click="ending = t">Selesaikan</button><button v-else-if="t.status === 'ended'" class="btn btn-sm btn-danger" @click="revokeAccess(t)">Cabut akses</button></td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="8" class="muted">Tidak ada penghuni sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>
