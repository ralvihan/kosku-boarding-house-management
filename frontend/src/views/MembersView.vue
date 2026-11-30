<script setup>
import { onMounted, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import { roleLabel } from '@/services/format'
import UserIdentity from '@/components/UserIdentity.vue'
import DataTable from '@/components/DataTable.vue'

const kos = useKos()
const members = ref([])
const code = ref('')
const error = ref('')
const message = ref('')
const removingID = ref(null)

async function load() {
  try {
    members.value = await api.get(kos.url('/members'))
  } catch (e) {
    error.value = e.message
  }
}

async function invite() {
  error.value = ''
  try {
    code.value = (await api.post(kos.url('/invites'))).code
  } catch (e) {
    error.value = e.message
  }
}

async function removeManager(member) {
  if (!window.confirm(`Keluarkan ${member.name} sebagai pengelola? Aksesnya ke kos ini akan dicabut.`)) return
  error.value = message.value = ''
  removingID.value = member.user_id
  try {
    await api.delete(kos.url(`/members/${member.user_id}`))
    message.value = `${member.name} sudah dikeluarkan dari kos.`
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    removingID.value = null
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err" style="margin-bottom: 1rem">{{ error }}</div>
  <div v-if="message" class="ok" style="margin-bottom: 1rem">{{ message }}</div>
  <div class="card">
    <h2>Undang pengelola</h2>
    <p class="muted small">Pengelola bisa mengurus kamar, penghuni, dan tagihan, tapi tidak bisa mengubah data kos atau memutuskan keringanan besar. Kode berlaku 7 hari dan sekali pakai.</p>
    <button class="btn btn-primary" @click="invite">Buat kode undangan</button>
    <p v-if="code" style="margin-bottom: 0">Kode: <span class="code">{{ code }}</span> <span class="muted small">(kirim ke calon pengelola, dia masukkan di halaman utama setelah login)</span></p>
  </div>
  <div class="card">
    <h2>Anggota</h2>
    <DataTable :items="members" search-placeholder="Cari nama, email, telepon, atau peran anggota..." :search-keys="['name', 'email', 'phone', 'role']" filter-key="role" :filters="[{ value: 'owner', label: 'Pemilik' }, { value: 'manager', label: 'Pengelola' }]">
    <template #default="{ items: pageItems }">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nama</th><th>Email</th><th>HP</th><th>Peran</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="m in pageItems" :key="m.user_id"><td><UserIdentity :name="m.name" :avatar-url="m.avatar_url" /></td><td>{{ m.email }}</td><td>{{ m.phone || '-' }}</td><td><span class="badge">{{ roleLabel[m.role] }}</span></td><td><button v-if="m.role === 'manager'" class="btn btn-sm btn-danger" :disabled="removingID === m.user_id" @click="removeManager(m)">{{ removingID === m.user_id ? 'Mengeluarkan…' : 'Keluarkan' }}</button><span v-else class="muted">-</span></td></tr>
          <tr v-if="!pageItems.length"><td colspan="5" class="muted">Tidak ada anggota sesuai pencarian/filter.</td></tr>
        </tbody>
      </table>
    </div>
    </template>
    </DataTable>
  </div>
</template>
