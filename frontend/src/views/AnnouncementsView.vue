<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api } from '@/services/api'
import { useKos } from '@/stores/kos'
import UserIdentity from '@/components/UserIdentity.vue'

const kos = useKos()
const list = ref([])
const error = ref('')
const message = ref('')
const saving = ref(false)
const editingId = ref(null)
const busyId = ref(null)
const form = reactive({ title: '', body: '' })
const editForm = reactive({ title: '', body: '' })

function formatTimestamp(value) {
  return new Date(String(value).replace(' ', 'T')).toLocaleString('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

async function load() {
  error.value = ''
  try {
    list.value = await api.get(kos.url('/announcements'))
  } catch (e) {
    error.value = e.status >= 500
      ? `${e.message}. Pastikan migrasi 005_announcement_edit_history.sql sudah dijalankan.`
      : e.message
  }
}

async function add() {
  error.value = ''
  saving.value = true
  try {
    await api.post(kos.url('/announcements'), { ...form })
    Object.assign(form, { title: '', body: '' })
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    saving.value = false
  }
}

function startEdit(announcement) {
  editingId.value = announcement.id
  Object.assign(editForm, { title: announcement.title, body: announcement.body })
}

function cancelEdit() {
  editingId.value = null
  Object.assign(editForm, { title: '', body: '' })
}

async function saveEdit(announcement) {
  error.value = ''
  message.value = ''
  busyId.value = announcement.id
  try {
    await api.put(kos.url(`/announcements/${announcement.id}`), { ...editForm })
    cancelEdit()
    message.value = 'Pengumuman berhasil diperbarui.'
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    busyId.value = null
  }
}

async function remove(announcement) {
  if (!window.confirm(`Hapus pengumuman "${announcement.title}"?`)) return
  error.value = ''
  busyId.value = announcement.id
  try {
    await api.delete(kos.url(`/announcements/${announcement.id}`))
    list.value = list.value.filter((item) => item.id !== announcement.id)
  } catch (e) {
    error.value = e.message
  } finally {
    busyId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div v-if="error" class="err announcements-error">{{ error }}</div>
  <div v-if="message" class="ok announcements-message">{{ message }}</div>
  <section v-if="kos.isStaff" class="card announcement-compose">
    <h2>Buat pengumuman</h2>
    <form class="stack" @submit.prevent="add">
      <label><span>Judul<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="form.title" required maxlength="150" /></label>
      <label><span>Isi<span class="required-mark" aria-hidden="true">*</span></span> <textarea v-model="form.body" rows="4" required maxlength="20000"></textarea></label>
      <div><button class="btn btn-primary" :disabled="saving">{{ saving ? 'Mengirim...' : 'Kirim pengumuman' }}</button></div>
    </form>
  </section>
  <section class="card announcements-list">
    <div class="row between announcements-heading">
      <h2>Pengumuman</h2>
      <span class="muted small">{{ list.length }} pengumuman</span>
    </div>
    <p v-if="!list.length" class="muted announcements-empty">Belum ada pengumuman.</p>
    <div v-else class="announcements-items">
      <article v-for="a in list" :key="a.id" class="announcement-item">
        <template v-if="editingId === a.id">
          <form class="stack" @submit.prevent="saveEdit(a)">
            <label><span>Judul<span class="required-mark" aria-hidden="true">*</span></span> <input v-model="editForm.title" required maxlength="150" /></label>
            <label><span>Isi<span class="required-mark" aria-hidden="true">*</span></span> <textarea v-model="editForm.body" rows="4" required maxlength="20000"></textarea></label>
            <div class="row announcement-actions">
              <button class="btn btn-primary" :disabled="busyId === a.id">{{ busyId === a.id ? 'Menyimpan...' : 'Simpan perubahan' }}</button>
              <button type="button" class="btn" :disabled="busyId === a.id" @click="cancelEdit">Batal</button>
            </div>
          </form>
        </template>
        <template v-else>
          <div class="row between announcement-title-row">
            <h3>{{ a.title }}</h3>
            <div v-if="kos.isStaff" class="row announcement-actions">
              <button type="button" class="btn btn-sm" :disabled="busyId === a.id" @click="startEdit(a)">Edit</button>
              <button type="button" class="btn btn-sm btn-danger" :disabled="busyId === a.id" @click="remove(a)">Hapus</button>
            </div>
          </div>
          <div class="muted small announcement-meta">
            <UserIdentity :name="a.author" :avatar-url="a.author_avatar_url" :size="24" />
            <span>Dibuat {{ formatTimestamp(a.created_at) }}</span>
          </div>
          <p class="announcement-body">{{ a.body }}</p>
          <details v-if="a.edit_history?.length" class="announcement-history">
            <summary>Riwayat edit ({{ a.edit_history.length }})</summary>
            <div v-for="(entry, index) in a.edit_history" :key="`${entry.edited_at}-${index}`" class="announcement-history-entry">
              <strong>Diedit oleh {{ entry.editor }} · {{ formatTimestamp(entry.edited_at) }}</strong>
              <p><span class="muted">Judul sebelumnya:</span> {{ entry.previous_title }}</p>
              <p class="announcement-previous-body"><span class="muted">Isi sebelumnya:</span> {{ entry.previous_body }}</p>
            </div>
          </details>
        </template>
      </article>
    </div>
  </section>
</template>

<style scoped>
.announcements-error { margin-bottom: 16px; }
.announcements-message { margin-bottom: 16px; }
.announcement-compose, .announcements-list { padding: clamp(18px, 2.2vw, 26px); }
.announcement-compose h2, .announcements-heading { margin-bottom: 16px; }
.announcement-compose textarea, .announcement-item textarea { resize: vertical; }
.announcements-items { display: grid; gap: 14px; }
.announcement-item { min-width: 0; padding: 18px; border: 1px solid var(--border); border-radius: 16px; background: #fff; }
.announcement-title-row { gap: 12px; }
.announcement-title-row h3 { margin: 0; }
.announcement-actions { flex: 0 0 auto; justify-content: flex-end; }
.announcement-meta { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
.announcement-body { margin: 14px 0 0; white-space: pre-wrap; overflow-wrap: anywhere; }
.announcements-empty { margin: 0; padding: 20px 0; }
.announcement-history { margin-top: 16px; padding-top: 12px; border-top: 1px solid var(--border); color: var(--muted); font-size: .82rem; }
.announcement-history summary { cursor: pointer; font-weight: 650; }
.announcement-history-entry { margin-top: 10px; padding: 12px; border-radius: 12px; background: var(--field); color: var(--ink); }
.announcement-history-entry strong { font-size: .8rem; }
.announcement-history-entry p { margin: 7px 0 0; overflow-wrap: anywhere; }
.announcement-previous-body { white-space: pre-wrap; }
@media (max-width: 620px) {
  .announcement-item { padding: 14px; }
  .announcement-title-row { align-items: flex-start; flex-direction: column; }
  .announcement-actions { width: 100%; justify-content: flex-start; }
}
</style>
