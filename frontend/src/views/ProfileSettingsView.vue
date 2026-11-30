<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useAuth } from '@/stores/auth'
import WorkspaceHeader from '@/components/WorkspaceHeader.vue'

const auth = useAuth()
const name = ref(auth.user?.name || '')
const phone = ref(auth.user?.phone || '')
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const selectedFile = ref(null)
const cropSource = ref('')
const cropImage = ref(null)
const zoom = ref(1)
const cropOffset = reactive({ x: 0, y: 0 })
const dragOrigin = ref(null)
const error = ref('')
const message = ref('')
const saving = ref(false)
const uploading = ref(false)
const passwordSaving = ref(false)
const CROP_SIZE = 240
const AVATAR_MAX_SIZE = 2 * 1024 * 1024

const imageScale = computed(() => {
  if (!cropImage.value) return 1
  return Math.max(CROP_SIZE / cropImage.value.naturalWidth, CROP_SIZE / cropImage.value.naturalHeight)
})
const cropImageStyle = computed(() => {
  if (!cropImage.value) return {}
  return {
    width: `${cropImage.value.naturalWidth * imageScale.value}px`,
    height: `${cropImage.value.naturalHeight * imageScale.value}px`,
    left: `calc(50% + ${cropOffset.x}px)`,
    top: `calc(50% + ${cropOffset.y}px)`,
    transform: `translate(-50%, -50%) scale(${zoom.value})`,
  }
})

watch(() => auth.user, (user) => {
  name.value = user?.name || ''
  phone.value = user?.phone || ''
}, { immediate: true })

function choosePhoto(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  error.value = ''
  message.value = ''
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    error.value = 'Format foto harus JPG, PNG, atau WEBP.'
    return
  }
  if (file.size > AVATAR_MAX_SIZE) {
    error.value = 'Ukuran foto maksimal 2 MB.'
    return
  }
  const source = URL.createObjectURL(file)
  const image = new Image()
  image.onload = () => {
    if (cropSource.value) URL.revokeObjectURL(cropSource.value)
    cropSource.value = source
    cropImage.value = image
    selectedFile.value = file
    zoom.value = 1
    cropOffset.x = 0
    cropOffset.y = 0
  }
  image.onerror = () => {
    URL.revokeObjectURL(source)
    error.value = 'Foto tidak bisa dibuka. Coba pilih gambar lain.'
  }
  image.src = source
}

function clampCropOffset() {
  if (!cropImage.value) return
  const width = cropImage.value.naturalWidth * imageScale.value * zoom.value
  const height = cropImage.value.naturalHeight * imageScale.value * zoom.value
  const maxX = Math.max(0, (width - CROP_SIZE) / 2)
  const maxY = Math.max(0, (height - CROP_SIZE) / 2)
  cropOffset.x = Math.max(-maxX, Math.min(maxX, cropOffset.x))
  cropOffset.y = Math.max(-maxY, Math.min(maxY, cropOffset.y))
}

function startCropDrag(event) {
  if (!cropImage.value) return
  dragOrigin.value = { x: event.clientX, y: event.clientY, offsetX: cropOffset.x, offsetY: cropOffset.y }
  event.currentTarget.setPointerCapture(event.pointerId)
}

function moveCrop(event) {
  if (!dragOrigin.value) return
  cropOffset.x = dragOrigin.value.offsetX + event.clientX - dragOrigin.value.x
  cropOffset.y = dragOrigin.value.offsetY + event.clientY - dragOrigin.value.y
  clampCropOffset()
}

function stopCropDrag() {
  dragOrigin.value = null
}

function resetCrop() {
  zoom.value = 1
  cropOffset.x = 0
  cropOffset.y = 0
}

function canvasBlob(canvas, quality) {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob) resolve(blob)
      else reject(new Error('Potongan foto gagal diproses.'))
    }, 'image/jpeg', quality)
  })
}

async function savePhoto() {
  if (!selectedFile.value || !cropImage.value) return
  error.value = ''
  message.value = ''
  uploading.value = true
  try {
    const canvas = document.createElement('canvas')
    canvas.width = 512
    canvas.height = 512
    const context = canvas.getContext('2d')
    if (!context) throw new Error('Browser tidak bisa memproses foto.')

    const scale = imageScale.value * zoom.value
    const drawnWidth = cropImage.value.naturalWidth * scale
    const drawnHeight = cropImage.value.naturalHeight * scale
    const outputScale = canvas.width / CROP_SIZE
    const left = (CROP_SIZE - drawnWidth) / 2 + cropOffset.x
    const top = (CROP_SIZE - drawnHeight) / 2 + cropOffset.y
    context.drawImage(
      cropImage.value,
      left * outputScale,
      top * outputScale,
      drawnWidth * outputScale,
      drawnHeight * outputScale,
    )

    let blob = await canvasBlob(canvas, 0.9)
    if (blob.size > AVATAR_MAX_SIZE) blob = await canvasBlob(canvas, 0.75)
    if (blob.size > AVATAR_MAX_SIZE) throw new Error('Hasil foto masih lebih dari 2 MB.')

    const form = new FormData()
    form.append('photo', new File([blob], 'profil.jpg', { type: 'image/jpeg' }))
    await auth.updateAvatar(form)
    selectedFile.value = null
    URL.revokeObjectURL(cropSource.value)
    cropSource.value = ''
    cropImage.value = null
    message.value = 'Foto profil berhasil diperbarui.'
  } catch (e) {
    error.value = e.message
  } finally {
    uploading.value = false
  }
}

function changeZoom(event) {
  zoom.value = Number(event.target.value)
  clampCropOffset()
}

onBeforeUnmount(() => {
  if (cropSource.value) URL.revokeObjectURL(cropSource.value)
})

async function saveProfile() {
  error.value = ''
  message.value = ''
  saving.value = true
  try {
    await auth.updateProfile({ name: name.value, phone: phone.value })
    message.value = 'Pengaturan akun berhasil disimpan.'
  } catch (e) {
    error.value = e.message
  } finally {
    saving.value = false
  }
}

async function savePassword() {
  error.value = ''
  message.value = ''
  if (newPassword.value !== confirmPassword.value) {
    error.value = 'Konfirmasi kata sandi baru belum sama.'
    return
  }
  passwordSaving.value = true
  try {
    await auth.changePassword({
      current_password: currentPassword.value,
      new_password: newPassword.value,
    })
    currentPassword.value = ''
    newPassword.value = ''
    confirmPassword.value = ''
    message.value = 'Kata sandi berhasil diubah.'
  } catch (e) {
    error.value = e.message
  } finally {
    passwordSaving.value = false
  }
}
</script>

<template>
  <main class="profile-page">
    <WorkspaceHeader title="Pengaturan akun" back-to="/app" back-label="← Kembali" />
    <section class="profile-content">
      <div class="profile-intro">
        <div class="eyebrow">Akun KosKu</div>
        <h1>Profil & pengaturan</h1>
        <p>Perbarui informasi dan foto yang tampil di akunmu.</p>
      </div>
      <div v-if="error" class="err profile-message">{{ error }}</div>
      <div v-if="message" class="ok profile-message">{{ message }}</div>

      <section class="card profile-card">
        <div class="profile-photo-section">
          <div class="profile-photo">
            <img v-if="auth.user?.avatar_url" :src="auth.user.avatar_url" alt="Foto profil" />
            <span v-else>{{ (auth.user?.name || 'A').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() }}</span>
          </div>
          <div class="profile-photo-info">
            <strong>Foto profil</strong>
            <small>JPG, PNG, atau WEBP · maksimal 2 MB</small>
            <div class="profile-photo-actions">
              <label class="btn profile-file-button">
                Pilih foto
                <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="uploading" @change="choosePhoto" />
              </label>
            </div>
          </div>
        </div>
        <div v-if="cropImage" class="avatar-editor">
          <div
            class="avatar-crop-window"
            aria-label="Geser foto untuk mengatur potongan"
            @pointerdown="startCropDrag"
            @pointermove="moveCrop"
            @pointerup="stopCropDrag"
            @pointercancel="stopCropDrag"
          >
            <img :src="cropSource" :style="cropImageStyle" alt="" draggable="false" />
            <span class="avatar-crop-guide"></span>
          </div>
          <p class="muted small">Geser foto di dalam lingkaran untuk mengatur posisinya.</p>
          <label class="avatar-zoom">Perbesar foto
            <input :value="zoom" type="range" min="1" max="3" step="0.01" @input="changeZoom" />
          </label>
          <div class="profile-photo-actions">
            <button type="button" class="btn" @click="resetCrop">Atur ulang</button>
            <button type="button" class="btn btn-primary" :disabled="uploading" @click="savePhoto">
              {{ uploading ? 'Menyimpan...' : 'Simpan foto' }}
            </button>
          </div>
        </div>
        <form class="profile-form" @submit.prevent="saveProfile">
          <label><span>Nama<span class="required-mark" aria-hidden="true">*</span></span>
            <input v-model.trim="name" required maxlength="100" autocomplete="name" />
          </label>
          <label>Email
            <input :value="auth.user?.email" readonly autocomplete="email" />
          </label>
          <label>Nomor telepon
            <input v-model.trim="phone" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="Opsional" />
          </label>
          <div class="profile-actions">
            <button class="btn btn-primary" :disabled="saving">{{ saving ? 'Menyimpan...' : 'Simpan perubahan' }}</button>
          </div>
        </form>
      </section>
      <section class="card profile-card password-card">
        <div>
          <h2>Ubah kata sandi</h2>
          <p class="muted small">Gunakan minimal 8 karakter. Kata sandi saat ini diperlukan untuk konfirmasi.</p>
        </div>
        <form class="profile-form" @submit.prevent="savePassword">
          <label><span>Kata sandi saat ini<span class="required-mark" aria-hidden="true">*</span></span>
            <input v-model="currentPassword" type="password" required maxlength="72" autocomplete="current-password" />
          </label>
          <label><span>Kata sandi baru<span class="required-mark" aria-hidden="true">*</span></span>
            <input v-model="newPassword" type="password" required minlength="8" maxlength="72" autocomplete="new-password" />
          </label>
          <label><span>Konfirmasi kata sandi baru<span class="required-mark" aria-hidden="true">*</span></span>
            <input v-model="confirmPassword" type="password" required minlength="8" maxlength="72" autocomplete="new-password" />
          </label>
          <div class="profile-actions">
            <button class="btn btn-primary" :disabled="passwordSaving">
              {{ passwordSaving ? 'Menyimpan...' : 'Ubah kata sandi' }}
            </button>
          </div>
        </form>
      </section>
    </section>
  </main>
</template>

<style scoped>
.profile-page { min-height: 100vh; padding: clamp(16px, 2.5vw, 32px); }
.profile-content { width: min(760px, 100%); margin: 0 auto; padding: 24px 0 48px; }
.profile-intro { margin-bottom: 18px; }
.profile-intro h1 { margin: 6px 0; font-size: 1.75rem; letter-spacing: -.05em; }
.profile-intro p { margin: 0; color: var(--muted); }
.profile-message { margin-bottom: 12px; }
.profile-card { padding: 20px; }
.password-card { margin-top: 16px; }
.password-card h2 { margin-bottom: 4px; }
.password-card > div > p { margin: 0; }
.profile-photo-section { display: flex; align-items: center; gap: 16px; padding-bottom: 18px; border-bottom: 1px solid var(--border); }
.profile-photo { display: grid; width: 80px; height: 80px; flex: 0 0 auto; place-items: center; overflow: hidden; border-radius: 50%; background: var(--accent-soft); color: var(--primary); font-size: 1.4rem; font-weight: 800; }
.profile-photo img { width: 100%; height: 100%; object-fit: cover; }
.profile-photo-info { display: grid; gap: 5px; }
.profile-photo-info > strong { font-size: .95rem; }
.profile-photo-info > small { color: var(--muted); font-size: .75rem; }
.profile-photo-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 5px; }
.avatar-editor { display: grid; justify-items: center; gap: 10px; padding: 18px 0; border-bottom: 1px solid var(--border); }
.avatar-crop-window { position: relative; width: min(240px, 100%); aspect-ratio: 1; overflow: hidden; border-radius: 50%; background: #e8e4df; cursor: grab; touch-action: none; user-select: none; }
.avatar-crop-window:active { cursor: grabbing; }
.avatar-crop-window img { position: absolute; max-width: none; max-height: none; pointer-events: none; }
.avatar-crop-guide { position: absolute; inset: 0; border: 2px solid rgba(255, 255, 255, .9); border-radius: 50%; pointer-events: none; }
.avatar-editor p { margin: 0; text-align: center; }
.avatar-zoom { width: min(320px, 100%); }
.avatar-zoom input { padding: 0; accent-color: var(--primary); }
.profile-file-button { display: inline-flex; position: relative; align-items: center; padding: .55rem 1.1rem; border-radius: 999px; background: var(--muted-bg); color: var(--ink); font-size: .85rem; font-weight: 600; cursor: pointer; }
.profile-file-button input { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); }
.profile-form { display: grid; gap: 14px; padding-top: 18px; }
.profile-actions { display: flex; justify-content: flex-end; }
@media (max-width: 520px) {
  .profile-page { padding: 16px; }
  .profile-card { padding: 16px; }
  .profile-photo-section { align-items: flex-start; }
  .profile-photo { width: 68px; height: 68px; }
}
</style>
