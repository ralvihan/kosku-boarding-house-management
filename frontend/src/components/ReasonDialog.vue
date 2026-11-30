<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  title: { type: String, default: 'Tambahkan catatan' },
  message: { type: String, default: '' },
  label: { type: String, default: 'Alasan (opsional)' },
  placeholder: { type: String, default: 'Tulis alasan atau catatan...' },
  confirmLabel: { type: String, default: 'Lanjutkan' },
  maxLength: { type: Number, default: 500 },
})
const emit = defineEmits(['update:modelValue', 'confirm'])
const reason = ref('')

watch(() => props.modelValue, (open) => {
  if (open) reason.value = ''
})

function close() {
  emit('update:modelValue', false)
}

function confirm() {
  emit('confirm', reason.value.trim())
  close()
}
</script>

<template>
  <Teleport to="body">
    <div v-if="modelValue" class="reason-backdrop" role="presentation" @click.self="close" @keydown.esc="close">
      <section class="reason-dialog" role="dialog" aria-modal="true" :aria-label="title">
        <div class="eyebrow">Konfirmasi tindakan</div>
        <h2>{{ title }}</h2>
        <p v-if="message" class="muted">{{ message }}</p>
        <form @submit.prevent="confirm">
          <label>{{ label }}
            <textarea v-model="reason" :maxlength="maxLength" rows="4" :placeholder="placeholder"></textarea>
          </label>
          <div class="reason-actions">
            <button type="button" class="btn" @click="close">Batal</button>
            <button type="submit" class="btn btn-primary">{{ confirmLabel }}</button>
          </div>
        </form>
      </section>
    </div>
  </Teleport>
</template>

<style scoped>
.reason-backdrop { position: fixed; z-index: 1000; inset: 0; display: grid; place-items: center; padding: 18px; background: rgba(24, 22, 20, .52); }
.reason-dialog { width: min(480px, 100%); padding: 24px; border: 1px solid var(--border); border-radius: 20px; background: var(--surface); box-shadow: 0 24px 80px rgba(0, 0, 0, .24); }
.reason-dialog h2 { margin: 5px 0 8px; }
.reason-dialog p { margin: 0 0 16px; }
.reason-dialog textarea { min-height: 100px; resize: vertical; }
.reason-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
</style>
