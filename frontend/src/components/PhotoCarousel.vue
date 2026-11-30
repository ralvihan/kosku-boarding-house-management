<script setup>
import { computed, ref } from 'vue'

// Carousel geser (scroll-snap, jadi swipe di HP jalan natural) dengan indikator model "batang":
// batang kecil, yang aktif memanjang. Sama dengan indikator geser daftar kos di landing page.
const props = defineProps({
  images: { type: Array, default: () => [] },
  alt: { type: String, default: '' },
  arrows: { type: Boolean, default: false },
})

const track = ref(null)
const index = ref(0)
const broken = ref({})
const shown = computed(() => props.images.filter((_, i) => !broken.value[i]))

function onScroll() {
  const el = track.value
  if (!el || !el.clientWidth) return
  index.value = Math.round(el.scrollLeft / el.clientWidth)
}
function go(i) {
  const el = track.value
  if (!el) return
  const n = Math.max(0, Math.min(shown.value.length - 1, i))
  el.scrollTo({ left: n * el.clientWidth, behavior: 'smooth' })
}
</script>

<template>
  <div class="pc">
    <div ref="track" class="pc-track" @scroll.passive="onScroll">
      <div v-for="(src, i) in images" :key="src + i" class="pc-slide" :hidden="broken[i]">
        <img :src="src" :alt="alt" :loading="i === 0 ? 'eager' : 'lazy'" draggable="false" @error="broken[i] = true" />
      </div>
    </div>
    <template v-if="arrows && shown.length > 1">
      <button type="button" class="pc-arrow prev" :disabled="index === 0" aria-label="Foto sebelumnya" @click="go(index - 1)">‹</button>
      <button type="button" class="pc-arrow next" :disabled="index >= shown.length - 1" aria-label="Foto berikutnya" @click="go(index + 1)">›</button>
    </template>
    <div v-if="shown.length > 1" class="pc-dots">
      <button v-for="(_, i) in shown" :key="i" type="button" class="pc-bar" :class="{ on: i === index }" :aria-label="`Foto ${i + 1}`" @click="go(i)"></button>
    </div>
    <slot />
  </div>
</template>

<style scoped>
.pc { position: relative; width: 100%; height: 100%; overflow: hidden; background: linear-gradient(145deg, #fbe3d6, #f0a384); }
.pc-track { display: flex; width: 100%; height: 100%; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; overscroll-behavior-x: contain; }
.pc-track::-webkit-scrollbar { display: none; }
.pc-slide { flex: 0 0 100%; height: 100%; scroll-snap-align: center; scroll-snap-stop: always; }
.pc-slide[hidden] { display: none; }
.pc-slide img { display: block; width: 100%; height: 100%; object-fit: cover; user-select: none; -webkit-user-drag: none; }

/* indikator: sama dengan .lp-bar di landing (batang tipis, aktif memanjang + warna aksen) */
.pc-dots { position: absolute; z-index: 3; top: var(--pc-dots-top, auto); left: 0; right: 0; bottom: var(--pc-dots-bottom, 16px); display: flex; justify-content: center; gap: 6px; pointer-events: none; }
.pc-bar { width: 18px; height: 4px; padding: 0; border: 0; border-radius: 2px; background: rgba(255, 255, 255, .55); cursor: pointer; pointer-events: auto; transition: width .3s ease, background .3s ease; }
.pc-bar:hover { background: rgba(255, 255, 255, .85); }
.pc-bar.on { width: 40px; background: #d9623b; }

.pc-arrow { position: absolute; z-index: 3; top: 50%; display: grid; width: 38px; height: 38px; place-items: center; padding: 0 0 3px; border: 0; border-radius: 50%; background: rgba(255, 255, 255, .92); color: #1d1b19; font-size: 1.4rem; line-height: 1; cursor: pointer; opacity: 0; transform: translateY(-50%); transition: opacity .2s, transform .15s; }
.pc:hover .pc-arrow { opacity: 1; }
.pc-arrow:hover { transform: translateY(-50%) scale(1.06); }
.pc-arrow:disabled { opacity: 0 !important; pointer-events: none; }
.pc-arrow.prev { left: 12px; }
.pc-arrow.next { right: 12px; }
@media (hover: none) { .pc-arrow { display: none; } }
</style>
