<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { rupiah, roomStatusLabel } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'

const kos = useKos()
const types = ref([])
const rooms = ref([])
const error = ref('')
const typeForm = reactive({ name: '', price_monthly: null, size_m2: null })
const editingType = ref(null)
const typeEditForm = reactive({ name: '', price_monthly: null, size_m2: null })
const roomForm = reactive({ room_type_id: '', number: '', floor: null })
const typeFilters = computed(() => types.value.map((type) => ({ value: type.name, label: type.name })))

async function load() {
  try {
    ;[types.value, rooms.value] = await Promise.all([api.get(kos.url('/room-types')), api.get(kos.url('/rooms'))])
  } catch (e) {
    error.value = e.message
  }
}

async function run(fn) {
  error.value = ''
  try {
    await fn()
    await load()
  } catch (e) {
    error.value = e.message
  }
}

const addType = () =>
  run(async () => {
    await api.post(kos.url('/room-types'), {
      name: typeForm.name,
      price_monthly: typeForm.price_monthly,
      size_m2: typeForm.size_m2 || null,
    })
    Object.assign(typeForm, { name: '', price_monthly: null, size_m2: null })
  })

function editType(type) {
  editingType.value = type
  Object.assign(typeEditForm, { name: type.name, price_monthly: type.price_monthly, size_m2: type.size_m2 })
}

const updateType = () =>
  run(async () => {
    await api.put(kos.url(`/room-types/${editingType.value.id}`), {
      name: typeEditForm.name,
      price_monthly: typeEditForm.price_monthly,
      size_m2: typeEditForm.size_m2 ?? null,
    })
    editingType.value = null
  })

function deleteType(type) {
  if (type.room_count > 0) {
    error.value = 'Tipe kamar yang masih dipakai kamar tidak bisa dihapus.'
    return
  }
  if (!window.confirm(`Hapus tipe kamar "${type.name}"?`)) return
  run(async () => {
    await api.delete(kos.url(`/room-types/${type.id}`))
    if (editingType.value?.id === type.id) editingType.value = null
  })
}

const addRoom = () =>
  run(async () => {
    await api.post(kos.url('/rooms'), {
      room_type_id: roomForm.room_type_id,
      number: roomForm.number,
      floor: roomForm.floor === null || roomForm.floor === '' ? null : roomForm.floor,
    })
    roomForm.number = ''
  })

const setStatus = (r, status) => run(() => api.patch(kos.url(`/rooms/${r.id}`), { status }))

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>

  <div v-if="kos.isOwner" class="card">
    <h2>Tipe kamar</h2>
    <form class="form-grid" @submit.prevent="addType">
      <label><span>Nama tipe<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="typeForm.name" required maxlength="100" placeholder="Standar / AC / Kamar mandi dalam" /></label>
      <label><span>Harga per bulan (Rp)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="typeForm.price_monthly" type="number" min="1" required /></label>
      <label>Luas (m²) <input v-model.number="typeForm.size_m2" type="number" min="0" step="0.5" /></label>
      <button class="btn btn-primary">Tambah tipe</button>
    </form>
    <DataTable :items="types" search-placeholder="Cari nama tipe, harga, atau ukuran kamar..." :search-keys="['name', 'price_monthly', 'size_m2', 'room_count']" filter-key="name" :filters="typeFilters">
    <template #default="{ items: pageItems }">
    <div class="table-wrap" style="margin-top: 1rem">
      <table>
        <thead><tr><th>Tipe</th><th>Harga / bulan</th><th>Luas</th><th>Jumlah kamar</th><th></th></tr></thead>
        <tbody>
          <tr v-for="t in pageItems" :key="t.id"><td>{{ t.name }}</td><td>{{ rupiah(t.price_monthly) }}</td><td>{{ t.size_m2 ? t.size_m2 + ' m²' : '-' }}</td><td>{{ t.room_count }}</td><td><div class="table-actions"><button type="button" class="icon-action" :title="`Ubah ${t.name}`" :aria-label="`Ubah ${t.name}`" @click="editType(t)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" /></svg></button><button type="button" class="icon-action danger" :disabled="t.room_count > 0" :title="t.room_count > 0 ? 'Tipe masih digunakan kamar' : `Hapus ${t.name}`" :aria-label="t.room_count > 0 ? `${t.name} masih digunakan kamar` : `Hapus ${t.name}`" @click="deleteType(t)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" /></svg></button></div></td></tr>
          <tr v-if="!pageItems.length"><td colspan="5" class="muted">Tidak ada tipe kamar sesuai pencarian.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
    <form v-if="editingType" class="form-grid" style="margin-top: 1rem" @submit.prevent="updateType">
      <label><span>Nama tipe<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="typeEditForm.name" required maxlength="100" /></label>
      <label><span>Harga per bulan (Rp)<span class="required-mark" aria-hidden="true">*</span></span> <input v-model.number="typeEditForm.price_monthly" type="number" min="1" required /></label>
      <label>Luas (m²) <input v-model.number="typeEditForm.size_m2" type="number" min="0" step="0.5" /></label>
      <div class="row"><button class="btn btn-primary">Simpan perubahan</button><button type="button" class="btn" @click="editingType = null">Batal</button></div>
      <p class="muted small" style="grid-column: 1 / -1; margin: 0">Harga baru dipakai untuk sewa berikutnya; harga sewa dan tagihan yang sudah dibuat tidak berubah.</p>
    </form>
  </div>

  <div class="card">
    <h2>Kamar</h2>
    <p v-if="!types.length" class="muted">Tambahkan tipe kamar dulu (oleh pemilik) sebelum membuat kamar.</p>
    <form v-else class="form-grid" @submit.prevent="addRoom">
      <label><span>Tipe<span class="required-mark" aria-hidden="true">*</span></span>
        <select v-model="roomForm.room_type_id" required>
          <option value="" disabled>Pilih tipe</option>
          <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }} · {{ rupiah(t.price_monthly) }}</option>
        </select>
      </label>
      <label><span>Nomor kamar<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="roomForm.number" required maxlength="20" /></label>
      <label>Lantai <input v-model.number="roomForm.floor" type="number" /></label>
      <button class="btn btn-primary">Tambah kamar</button>
    </form>
    <DataTable :items="rooms" search-placeholder="Cari nomor kamar, tipe, penghuni, atau status..." :search-keys="['number', 'type_name', 'floor', 'resident_name', 'status']" filter-key="status" :filters="[{ value: 'available', label: 'Kosong' }, { value: 'occupied', label: 'Terisi' }, { value: 'maintenance', label: 'Perbaikan' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap" style="margin-top: 1rem">
      <table>
        <thead><tr><th>No.</th><th>Tipe</th><th>Lantai</th><th>Status</th><th>Penghuni</th><th></th></tr></thead>
        <tbody>
          <tr v-for="r in pageItems" :key="r.id">
            <td><strong>{{ r.number }}</strong></td><td>{{ r.type_name }}</td><td>{{ r.floor ?? '-' }}</td>
            <td><span class="badge" :class="{ good: r.status === 'occupied', warn: r.status === 'maintenance' }">{{ roomStatusLabel[r.status] }}</span></td>
            <td><UserIdentity v-if="r.resident_name" :name="r.resident_name" :avatar-url="r.resident_avatar_url" /><span v-else>-</span></td>
            <td>
              <button v-if="r.status === 'available'" class="btn btn-sm" @click="setStatus(r, 'maintenance')">Tandai perbaikan</button>
              <button v-else-if="r.status === 'maintenance'" class="btn btn-sm" @click="setStatus(r, 'available')">Tandai kosong</button>
            </td>
          </tr>
          <tr v-if="!pageItems.length"><td colspan="6" class="muted">Tidak ada kamar sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>
