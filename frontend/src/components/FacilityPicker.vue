<script setup>
import { ref } from 'vue'

// v-model = array nama fasilitas. Pilih dari saran atau ketik sendiri.
const model = defineModel({ type: Array, default: () => [] })
const custom = ref('')
const editingFacility = ref('')
const editingValue = ref('')
const editError = ref('')

const PRESETS = [
  'WiFi', 'AC', 'Kamar mandi dalam', 'Kasur', 'Lemari', 'Meja belajar', 'Water heater', 'Dapur bersama',
  'Laundry', 'Parkir motor', 'Parkir mobil', 'CCTV', 'Penjaga 24 jam', 'Listrik termasuk', 'Air termasuk', 'Rooftop', 'Musholla',
]

const has = (f) => model.value.some((x) => x.toLowerCase() === f.toLowerCase())

function toggle(f) {
  model.value = has(f) ? model.value.filter((x) => x.toLowerCase() !== f.toLowerCase()) : [...model.value, f]
}

function addCustom() {
  const f = custom.value.trim().slice(0, 50)
  custom.value = ''
  if (f && !has(f) && model.value.length < 30) model.value = [...model.value, f]
}

function editFacility(f) {
  editingFacility.value = f
  editingValue.value = f
  editError.value = ''
}

function saveFacility() {
  const value = editingValue.value.trim().slice(0, 50)
  if (!value) {
    editError.value = 'Nama fasilitas tidak boleh kosong.'
    return
  }
  if (model.value.some((f) => f !== editingFacility.value && f.toLowerCase() === value.toLowerCase())) {
    editError.value = 'Fasilitas tersebut sudah ada.'
    return
  }
  model.value = model.value.map((f) => f === editingFacility.value ? value : f)
  editingFacility.value = ''
  editingValue.value = ''
  editError.value = ''
}

function removeFacility(f) {
  model.value = model.value.filter((item) => item !== f)
  if (editingFacility.value === f) editingFacility.value = ''
}
</script>

<template>
  <div class="fp">
    <div class="fp-chips">
      <button v-for="f in PRESETS" :key="f" type="button" class="fp-chip" :class="{ on: has(f) }" :aria-pressed="has(f)" :title="`${has(f) ? 'Hapus' : 'Tambahkan'} fasilitas ${f}`" @click="toggle(f)">{{ f }}</button>
    </div>
    <div v-if="model.length" class="fp-custom-list">
      <strong>Fasilitas dipilih</strong>
      <div class="fp-customs">
      <div
        v-for="f in model"
        :key="`c-${f}`"
        class="fp-custom"
      >
        <template v-if="editingFacility === f">
          <input v-model="editingValue" class="fp-edit-input" maxlength="50" :aria-label="`Ubah fasilitas ${f}`" @keydown.enter.prevent="saveFacility" />
          <button type="button" class="fp-action" title="Simpan perubahan" aria-label="Simpan perubahan" @click="saveFacility">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6" /></svg>
          </button>
          <button type="button" class="fp-action" title="Batal" aria-label="Batal" @click="editingFacility = ''">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
          </button>
        </template>
        <template v-else>
          <span>{{ f }}</span>
          <button type="button" class="fp-action" :title="`Ubah ${f}`" :aria-label="`Ubah ${f}`" @click="editFacility(f)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" /></svg>
          </button>
          <button type="button" class="fp-action danger" :title="`Hapus ${f}`" :aria-label="`Hapus ${f}`" @click="removeFacility(f)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" /></svg>
          </button>
        </template>
      </div>
      </div>
    </div>
    <p v-if="editError" class="fp-error">{{ editError }}</p>
    <div class="fp-add">
      <input v-model="custom" maxlength="50" placeholder="Fasilitas lain, mis. Kulkas bersama" @keydown.enter.prevent="addCustom" />
      <button type="button" class="btn btn-sm" @click="addCustom">Tambah</button>
    </div>
  </div>
</template>

<style scoped>
.fp { display: grid; gap: 10px; }
.fp-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.fp-chip { padding: 7px 14px; border: 1px solid #e4e1dd; border-radius: 999px; background: #fff; color: #4a4642; font: inherit; font-size: .8rem; cursor: pointer; transition: background .15s, border-color .15s, color .15s; }
.fp-chip:hover { border-color: #d9623b; }
.fp-chip.on { border-color: #d9623b; background: #d9623b; color: #fff; }
.fp-custom-list { display: grid; gap: 7px; color: #7a7570; font-size: .78rem; }
.fp-customs { display: flex; flex-wrap: wrap; gap: 8px; }
.fp-custom { display: inline-flex; min-height: 36px; align-items: center; gap: 6px; padding: 3px 5px 3px 12px; border: 1px solid #d9623b; border-radius: 999px; background: #fff7f3; color: #4a4642; font-size: .8rem; }
.fp-edit-input { width: 180px; padding: 4px 8px; border-radius: 999px; }
.fp-action { display: inline-grid; width: 26px; height: 26px; flex: 0 0 auto; place-items: center; padding: 0; border: 0; border-radius: 50%; background: #f0ede9; color: #4a4642; cursor: pointer; }
.fp-action:hover { background: #e4e1dd; }
.fp-action.danger { color: #c23b3b; }
.fp-action.danger:hover { background: #fde7e4; }
.fp-action svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-linecap: round; stroke-linejoin: round; stroke-width: 1.8; }
.fp-error { margin: 0; color: #c23b3b; font-size: .78rem; }
.fp-add { display: flex; gap: 8px; }
.fp-add input { flex: 1; min-width: 0; }
</style>
