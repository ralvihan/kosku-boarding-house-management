<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, tanggal, bulan, invoiceBadge } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'

const kos = useKos()
const invoices = ref([])
const error = ref('')
const msg = ref('')
const showingEnded = ref(false)
const active = ref(null) // tagihan yang sedang diberi tunai/keringanan
const mode = ref('cash')
const cash = reactive({ amount: 0, note: '' })
const adj = reactive({ type: 'extend', amount: 0, promised_date: '', reason: '' })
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

async function load() {
  error.value = ''
  try {
    const tenancyStatus = showingEnded.value ? 'ended' : 'active'
    invoices.value = await api.get(kos.url(`/invoices?tenancy_status=${tenancyStatus}`))
  } catch (e) {
    error.value = e.message
  }
}

async function toggleEndedInvoices() {
  showingEnded.value = !showingEnded.value
  active.value = null
  await load()
}

function open(inv, m) {
  active.value = inv
  mode.value = m
  msg.value = error.value = ''
  cash.amount = inv.remaining
  cash.note = ''
  Object.assign(adj, { type: 'extend', amount: inv.remaining, promised_date: '', reason: '' })
}

async function submit(fn) {
  error.value = msg.value = ''
  try {
    await fn()
    active.value = null
    await load()
  } catch (e) {
    error.value = e.message
  }
}

const payCash = () =>
  submit(async () => {
    await api.post(kos.url(`/invoices/${active.value.id}/cash`), { amount: cash.amount, note: cash.note })
    msg.value = 'Pembayaran tunai dicatat.'
  })

const adjust = () =>
  submit(async () => {
    const body = { type: adj.type, reason: adj.reason }
    if (adj.type === 'extend') body.promised_date = adj.promised_date
    if (adj.type === 'reduce') body.amount = adj.amount
    const { status } = await api.post(kos.url(`/invoices/${active.value.id}/adjust`), body)
    msg.value = status === 'approved' ? 'Keringanan diterapkan.' : 'Diajukan ke pemilik, menunggu persetujuan di menu Persetujuan.'
  })

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
  <div v-if="msg" class="ok" style="margin-bottom: 1rem">{{ msg }}</div>

  <div v-if="active" class="card">
    <h3>Kamar {{ active.room_number }} · <UserIdentity :name="active.resident_name" :avatar-url="active.resident_avatar_url" /> · {{ bulan(active.period) }}</h3>
    <p class="muted small">Sisa tagihan {{ rupiah(active.remaining) }} dari {{ rupiah(active.amount) }}</p>
    <div class="row" style="margin-bottom: .75rem">
      <button class="btn btn-sm" :class="{ 'btn-primary': mode === 'cash' }" @click="mode = 'cash'">Catat bayar tunai</button>
      <button class="btn btn-sm" :class="{ 'btn-primary': mode === 'adjust' }" @click="mode = 'adjust'">Beri keringanan</button>
      <button class="btn btn-sm" @click="active = null">Tutup</button>
    </div>

    <form v-if="mode === 'cash'" class="form-grid" @submit.prevent="payCash">
      <label><span>Nominal (Rp)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="cash.amount" type="number" min="1" :max="active.remaining" required /></label>
      <label>Catatan <input v-model="cash.note" maxlength="255" /></label>
      <button class="btn btn-primary">Simpan</button>
    </form>

    <form v-else class="form-grid" @submit.prevent="adjust">
      <label>Jenis
        <select v-model="adj.type">
          <option value="extend">Tunda (beri tanggal janji)</option>
          <option value="reduce">Kurangi nominal</option>
          <option value="waive">Putihkan sisa tagihan</option>
        </select>
      </label>
      <label v-if="adj.type === 'extend'"><span>Janji bayar tanggal<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="adj.promised_date" type="date" required /></label>
      <label v-if="adj.type === 'reduce'"><span>Dikurangi (Rp)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="adj.amount" type="number" min="1" :max="active.remaining" required /></label>
      <label><span>Alasan (wajib)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="adj.reason" required maxlength="255" /></label>
      <button class="btn btn-primary">Terapkan</button>
    </form>
    <p v-if="mode === 'adjust' && kos.role === 'manager'" class="muted small" style="margin-bottom: 0">
      Sebagai pengelola: tunda maksimal 14 hari dari jatuh tempo langsung berlaku. Selain itu menjadi pengajuan ke pemilik.
    </p>
  </div>

  <div class="card">
    <div class="row between">
      <h2>{{ showingEnded ? 'Arsip tagihan penghuni keluar' : 'Tagihan aktif' }}</h2>
      <button class="btn btn-sm" @click="toggleEndedInvoices">{{ showingEnded ? 'Kembali ke tagihan aktif' : 'Lihat arsip penghuni keluar' }}</button>
    </div>
    <p class="muted small">Tagihan adalah kewajiban sewa; pembayaran adalah transaksi yang masuk. Konfirmasi menyetujui transaksi tersebut, bukan otomatis melunasi seluruh tagihan. Pembayaran sebagian akan berstatus “Sebagian”; tagihan lunas setelah seluruh sisa dibayar.</p>
    <p class="muted small">Keringanan diatur dari tombol “Keringanan” pada tagihan. Pemilik dapat menyetujui langsung; pengelola hanya dapat menunda maksimal 14 hari secara langsung, selebihnya perlu persetujuan pemilik.</p>
    <p v-if="showingEnded" class="muted small">Riwayat ini hanya untuk arsip. Tagihan dan transaksi tetap tersimpan, tetapi tidak dapat diberi tindakan dari sini.</p>
    <DataTable :key="showingEnded ? 'ended-invoices' : 'active-invoices'" :items="tableInvoices" search-placeholder="Cari penghuni, nomor kamar, periode, atau status tagihan..." priority-key="attention_priority" :priority-values="['verification', 'overdue', 'partial']" :search-keys="['period', 'room_number', 'resident_name', 'table_status']" filter-key="table_status" :filters="[{ value: 'overdue', label: 'Telat' }, { value: 'unpaid', label: 'Belum bayar' }, { value: 'pending_verification', label: 'Menunggu verifikasi' }, { value: 'partial', label: 'Sebagian' }, { value: 'paid', label: 'Lunas' }, { value: 'waived', label: 'Diputihkan' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Periode</th><th>Kamar</th><th>Penghuni</th><th>Tagihan</th><th>Sudah dibayar</th><th>Sisa</th><th>Jatuh tempo</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <tr v-for="i in pageItems" :key="i.id">
            <td>{{ bulan(i.period) }}</td><td><strong>{{ i.room_number }}</strong></td><td><UserIdentity :name="i.resident_name" :avatar-url="i.resident_avatar_url" /></td>
            <td>{{ rupiah(i.amount) }}<div v-if="i.reduced" class="muted small">keringanan {{ rupiah(i.reduced) }}</div></td>
            <td>{{ rupiah(i.paid) }}</td><td>{{ rupiah(i.remaining) }}</td>
            <td>{{ tanggal(i.effective_due) }}<div v-if="i.promised_date" class="muted small">semula {{ tanggal(i.due_date) }}</div></td>
            <td><span class="badge" :class="invoiceBadge(i).tone">{{ invoiceBadge(i).text }}</span></td>
            <td class="row" style="flex-wrap: nowrap">
              <template v-if="!showingEnded && ['unpaid', 'pending_verification', 'partial'].includes(i.status)">
                <button class="btn btn-sm" @click="open(i, 'cash')">Tunai</button>
                <button class="btn btn-sm" @click="open(i, 'adjust')">Keringanan</button>
              </template>
            </td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="9" class="muted">Tidak ada tagihan sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>
