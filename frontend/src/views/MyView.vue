<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, tanggal, bulan, hariIni, invoiceBadge } from '@/services/format'
import DataTable from '@/components/DataTable.vue'

const kos = useKos()
const tenancy = ref(null)
const invoices = ref([])
const requests = ref([])
const error = ref('')
const msg = ref('')
const savingPrivacy = ref(false)
const paying = ref(null)
const pay = reactive({ amount: 0, file: null })
const req = reactive({ type: 'checkout', months: 3, end_date: hariIni() })

const reqLabel = { pending: 'Menunggu', approved: 'Disetujui', rejected: 'Ditolak' }
const reqTone = { pending: 'warn', approved: 'good', rejected: 'bad' }
const canRenew = computed(() => tenancy.value?.lease_type === 'fixed')
const thisMonth = hariIni().slice(0, 7)
const live = (i) => i.status !== 'cancelled'
const active = computed(() => invoices.value.filter(live))

const totalPaid = computed(() => active.value.reduce((sum, i) => sum + i.paid, 0))
const totalRemaining = computed(() => active.value.reduce((sum, i) => sum + i.remaining, 0))
const paidMonths = computed(() => active.value.filter((i) => i.status === 'paid').length)
const currentInvoice = computed(() => active.value.find((i) => i.period === thisMonth))
const currentBadge = computed(() => (currentInvoice.value ? invoiceBadge(currentInvoice.value) : { text: 'Belum ada tagihan', tone: '' }))
const tableInvoices = computed(() => invoices.value
  .map((invoice) => ({
    ...invoice,
    table_status: invoice.has_pending_payment || invoice.status === 'pending_verification'
      ? 'pending_verification'
      : invoice.overdue ? 'overdue' : invoice.status,
    attention_priority: invoice.has_pending_payment || invoice.status === 'pending_verification'
      ? 'verification'
      : invoice.overdue ? 'overdue' : invoice.status === 'partial' ? 'partial' : 'regular',
  }))
  .sort((a, b) => b.period.localeCompare(a.period) || a.room_number.localeCompare(b.room_number)))

const chartRows = computed(() => [...active.value].sort((a, b) => a.period.localeCompare(b.period)).slice(-6))
const chartMax = computed(() => Math.max(1, ...chartRows.value.flatMap((i) => [i.amount - i.reduced, i.paid])))
const barHeight = (value) => `${Math.max(value ? 5 : 0, Math.round((value / chartMax.value) * 100))}%`
const compact = (value) => new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 }).format(value)
const monthShort = (period) => new Date(`${period}-01T00:00:00`).toLocaleDateString('id-ID', { month: 'short' })

async function load() {
  try {
    const [t, inv, rq] = await Promise.all([
      api.get(kos.url('/my/tenancy')), api.get(kos.url('/my/invoices')), api.get(kos.url('/my/requests')),
    ])
    tenancy.value = t[0] || null
    invoices.value = inv
    requests.value = rq
    if (!canRenew.value) req.type = 'checkout'
  } catch (e) {
    error.value = e.message
  }
}

function startPay(inv) {
  paying.value = inv
  pay.amount = inv.remaining
  pay.file = null
  msg.value = error.value = ''
}

async function submitPay() {
  error.value = msg.value = ''
  if (!pay.file) {
    error.value = 'Pilih foto/PDF bukti transfer dulu.'
    return
  }
  const fd = new FormData()
  fd.append('amount', pay.amount)
  fd.append('proof', pay.file)
  try {
    await api.upload(kos.url(`/my/invoices/${paying.value.id}/pay`), fd)
    msg.value = 'Bukti terkirim. Menunggu konfirmasi pengelola.'
    paying.value = null
    await load()
  } catch (e) {
    error.value = e.message
  }
}

async function submitRequest() {
  error.value = msg.value = ''
  try {
    await api.post(kos.url('/my/requests'), {
      type: req.type,
      months: req.type === 'renew' ? req.months : 0,
      end_date: req.type === 'checkout' ? req.end_date : '',
    })
    msg.value = 'Pengajuan terkirim ke pengelola.'
    await load()
  } catch (e) {
    error.value = e.message
  }
}

async function setDirectoryVisibility(hidden) {
  if (!tenancy.value || savingPrivacy.value) return
  savingPrivacy.value = true
  error.value = ''
  try {
    await api.patch(kos.url('/my/directory-visibility'), { hidden })
    tenancy.value.directory_hidden = hidden
    msg.value = hidden ? 'Namamu disembunyikan dari penghuni lain.' : 'Namamu dapat dilihat penghuni lain dengan sensor.'
  } catch (e) {
    error.value = e.message
  } finally {
    savingPrivacy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
  <div v-if="msg" class="ok" style="margin-bottom: 1rem">{{ msg }}</div>

  <div class="stat-grid">
    <div class="card stat-card stat-accent">
      <div class="muted small">Total sudah dibayar</div>
      <div class="stat">{{ rupiah(totalPaid) }}</div>
      <div class="muted small">dari semua tagihan</div>
    </div>
    <div class="card stat-card">
      <div class="muted small">Bulan lunas</div>
      <div class="stat">{{ paidMonths }} <span class="muted small">dari {{ active.length }} bulan</span></div>
      <div class="muted small">tagihan yang sudah lunas</div>
    </div>
    <div class="card stat-card">
      <div class="muted small">Sisa tagihan</div>
      <div class="stat" :style="{ color: totalRemaining ? 'var(--bad)' : 'var(--good)' }">{{ rupiah(totalRemaining) }}</div>
      <div class="muted small">{{ totalRemaining ? 'belum dibayar' : 'tidak ada tunggakan' }}</div>
    </div>
    <div class="card stat-card stat-dark">
      <div class="muted small">Bulan ini ({{ bulan(thisMonth) }})</div>
      <div><span class="badge" :class="currentBadge.tone">{{ currentBadge.text }}</span></div>
      <div class="muted small">{{ currentInvoice ? `Sisa ${rupiah(currentInvoice.remaining)}` : 'Belum ada tagihan bulan ini' }}</div>
    </div>
  </div>

  <div class="dashboard-charts">
    <section class="card chart-card">
      <div class="row between">
        <div><h2>Riwayat pembayaran</h2><p class="muted small" style="margin: 0">Tagihan dan yang sudah dibayar, 6 bulan terakhir</p></div>
        <div class="chart-legend"><span><i class="legend-expected"></i>Tagihan</span><span><i class="legend-collected"></i>Dibayar</span></div>
      </div>
      <p v-if="!chartRows.length" class="muted">Belum ada tagihan.</p>
      <div v-else class="bar-chart" :style="{ gridTemplateColumns: `repeat(${chartRows.length}, minmax(0, 1fr))` }">
        <div v-for="i in chartRows" :key="i.id" class="bar-chart-month">
          <div class="bar-chart-values"><span>{{ compact(i.amount - i.reduced) }}</span><span>{{ compact(i.paid) }}</span></div>
          <div class="bar-pair">
            <div class="bar bar-expected" :style="{ height: barHeight(i.amount - i.reduced) }" :title="`Tagihan: ${rupiah(i.amount - i.reduced)}`"></div>
            <div class="bar bar-collected" :style="{ height: barHeight(i.paid) }" :title="`Dibayar: ${rupiah(i.paid)}`"></div>
          </div>
          <span class="bar-chart-label">{{ monthShort(i.period) }}</span>
        </div>
      </div>
    </section>

    <section class="card chart-card occupancy-card">
      <h2>Sewa saya</h2>
      <p v-if="!tenancy" class="muted">Kamu tidak punya sewa aktif di kos ini.</p>
      <div v-else class="stack">
        <div><div class="muted small">Kamar</div><div class="stat">{{ tenancy.room_number }}</div></div>
        <div><div class="muted small">Harga per bulan</div><strong>{{ rupiah(tenancy.monthly_price) }}</strong></div>
        <div><div class="muted small">Jatuh tempo</div><strong>Tanggal {{ tenancy.due_day }}</strong></div>
        <div>
          <div class="muted small">Masa sewa</div>
          <strong>{{ tenancy.lease_type === 'monthly' ? 'Bulanan, lanjut otomatis' : `Sampai ${tanggal(tenancy.end_date)}` }}</strong>
          <div v-if="tenancy.end_date && tenancy.days_left !== null" class="muted small">{{ tenancy.days_left < 0 ? `lewat ${-tenancy.days_left} hari` : `${tenancy.days_left} hari lagi` }}</div>
        </div>
      </div>
    </section>
  </div>

  <div v-if="paying" class="card" style="margin-bottom: 12px">
    <h3>Bayar tagihan {{ bulan(paying.period) }}</h3>
    <p class="muted small">Sisa tagihan {{ rupiah(paying.remaining) }}. Transfer dulu ke pengelola, lalu unggah bukti di sini.</p>
    <form class="form-grid" @submit.prevent="submitPay">
      <label><span>Nominal yang dibayar (Rp)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="pay.amount" type="number" min="1" :max="paying.remaining" required /></label>
      <label><span>Bukti transfer (JPG/PNG/WEBP/PDF, maks 5 MB)<span class="required-mark" aria-hidden="true">*</span></span> <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required @change="pay.file = $event.target.files[0]" /></label>
      <div class="row"><button class="btn btn-primary">Kirim</button><button type="button" class="btn" @click="paying = null">Batal</button></div>
    </form>
  </div>

  <div class="card" style="margin-bottom: 12px">
    <h2>Tagihan saya</h2>
    <p class="muted small">Pembayaran transfer berstatus menunggu sampai dikonfirmasi pengelola. Jika baru membayar sebagian, sisa tagihan tetap muncul sampai seluruhnya terbayar.</p>
    <DataTable :items="tableInvoices" search-placeholder="Cari periode atau status tagihan..." priority-key="attention_priority" :priority-values="['verification', 'overdue', 'partial']" :search-keys="['period', 'table_status']" filter-key="table_status" :filters="[{ value: 'overdue', label: 'Telat' }, { value: 'unpaid', label: 'Belum bayar' }, { value: 'pending_verification', label: 'Menunggu verifikasi' }, { value: 'partial', label: 'Sebagian' }, { value: 'paid', label: 'Lunas' }, { value: 'waived', label: 'Diputihkan' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Periode</th><th>Tagihan</th><th>Sudah dibayar</th><th>Sisa</th><th>Jatuh tempo</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <tr v-for="i in pageItems" :key="i.id">
            <td>{{ bulan(i.period) }}</td>
            <td>{{ rupiah(i.amount) }}<div v-if="i.reduced" class="muted small">keringanan {{ rupiah(i.reduced) }}</div></td>
            <td>{{ rupiah(i.paid) }}</td>
            <td>{{ rupiah(i.remaining) }}</td>
            <td>{{ tanggal(i.effective_due) }}<div v-if="i.promised_date" class="muted small">janji bayar, semula {{ tanggal(i.due_date) }}</div></td>
            <td><span class="badge" :class="invoiceBadge(i).tone">{{ invoiceBadge(i).text }}</span></td>
            <td><button v-if="['unpaid', 'partial', 'pending_verification'].includes(i.status) && i.remaining > 0" class="btn btn-sm btn-primary" @click="startPay(i)">Bayar</button></td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="7" class="muted">Tidak ada tagihan sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>

  <div v-if="tenancy" class="card privacy-card" style="margin-bottom: 12px">
    <div>
      <h2>Privasi nama di daftar penghuni</h2>
      <p class="muted small">Pemilik kos tetap dapat melihat nama lengkapmu. Pilihan ini hanya mengatur apakah penghuni lain dapat melihat namamu dalam bentuk tersensor.</p>
    </div>
    <label class="privacy-toggle"><input :checked="!tenancy.directory_hidden" type="checkbox" :disabled="savingPrivacy" @change="setDirectoryVisibility(!$event.target.checked)" /><span>{{ tenancy.directory_hidden ? 'Namaku disembunyikan' : 'Tampilkan nama tersensor' }}</span></label>
  </div>

  <div v-if="tenancy" class="card">
    <h2>Perpanjang atau keluar</h2>
    <form class="form-grid" @submit.prevent="submitRequest">
      <label>Pengajuan
        <select v-model="req.type"><option v-if="canRenew" value="renew">Perpanjang sewa</option><option value="checkout">Keluar dari kos</option></select>
      </label>
      <label v-if="req.type === 'renew'"><span>Perpanjang (bulan)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="req.months" type="number" min="1" max="24" required /></label>
      <label v-if="req.type === 'checkout'"><span>Tanggal keluar<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="req.end_date" type="date" :min="hariIni()" required /></label>
      <button class="btn btn-primary">Ajukan</button>
    </form>
    <p v-if="!canRenew" class="muted small">Sewa bulanan lanjut otomatis tiap bulan, jadi tidak perlu perpanjang.</p>
    <DataTable v-if="requests.length" :items="requests" search-placeholder="Cari jenis, status, atau catatan pengajuan..." :search-keys="['type', 'status', 'note', 'requested_end_date']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Disetujui' }, { value: 'rejected', label: 'Ditolak' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap" style="margin-top: 1rem">
      <table>
        <thead><tr><th>Jenis</th><th>Detail</th><th>Status</th><th>Catatan</th></tr></thead>
        <tbody>
          <tr v-for="r in pageItems" :key="r.id">
            <td>{{ r.type === 'renew' ? 'Perpanjang' : 'Keluar' }}</td>
            <td>{{ r.type === 'renew' ? `${r.requested_months} bulan` : tanggal(r.requested_end_date) }}</td>
            <td><span class="badge" :class="reqTone[r.status]">{{ reqLabel[r.status] }}</span></td>
            <td style="white-space: normal">{{ r.note || '-' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>