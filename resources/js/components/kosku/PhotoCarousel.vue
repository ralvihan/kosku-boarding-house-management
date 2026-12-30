<script setup>
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue'

// Carousel geser (scroll-snap, jadi swipe di HP jalan natural) dengan indikator model "batang":
// batang kecil, yang aktif memanjang. Sama dengan indikator geser daftar kos di landing page.
const props = defineProps({
  images: { type: Array, default: () => [] },
  alt: { type: String, default: '' },
  arrows: { type: Boolean, default: false },
  below: { type: Boolean, default: false },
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
  const len = shown.value.length
  if (!len) return
  const n = (i + len) % len
  el.scrollTo({ left: n * el.clientWidth, behavior: 'smooth' })
}

// Di ujung, geseran berikutnya balik ke sisi satunya.
let mulai = null
let kunci = 0
function lewatUjung(arah, dari) {
  const akhir = shown.value.length - 1
  if (akhir < 1) return
  if (arah > 0 && dari >= akhir) go(0)
  else if (arah < 0 && dari <= 0) go(akhir)
}
function onTouchStart(e) {
  mulai = { x: e.touches[0].clientX, y: e.touches[0].clientY, i: index.value }
}
function onTouchEnd(e) {
  if (!mulai) return
  const dx = mulai.x - e.changedTouches[0].clientX
  const dy = mulai.y - e.changedTouches[0].clientY
  if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) lewatUjung(dx, mulai.i)
  mulai = null
}
function onWheel(e) {
  if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return
  // jeda sampai geseran trackpad (termasuk sisa momentumnya) selesai
  const baru = e.timeStamp - kunci > 250
  kunci = e.timeStamp
  if (baru) lewatUjung(e.deltaX, index.value)
}
</script>

<template>
  <div class="pc" :class="{ below }">
    <div ref="track" class="pc-track" @scroll.passive="onScroll" @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd" @wheel.passive="onWheel">
      <div v-for="(src, i) in images" :key="src + i" class="pc-slide" :hidden="broken[i]">
        <img :src="src" :alt="alt" :loading="i === 0 ? 'eager' : 'lazy'" draggable="false" @error="broken[i] = true" />
      </div>
    </div>
    <template v-if="arrows && shown.length > 1">
      <button type="button" class="pc-arrow prev" aria-label="Foto sebelumnya" @click="go(index - 1)"><ChevronLeft class="mx-auto size-5" aria-hidden="true" /></button>
      <button type="button" class="pc-arrow next" aria-label="Foto berikutnya" @click="go(index + 1)"><ChevronRight class="mx-auto size-5" aria-hidden="true" /></button>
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
.pc.below { height: auto; overflow: visible; background: none; }
.pc.below .pc-track { height: auto; aspect-ratio: 16 / 9; border-radius: 1rem; background: #f4eeea; }
.pc.below .pc-dots { position: static; align-items: center; margin-top: 12px; }
.pc.below .pc-bar { width: 8px; height: 8px; border-radius: 999px; background: #b8b4b1; }
.pc.below .pc-bar.on { width: 28px; height: 4px; background: #d9623b; }
.pc.below .pc-arrow { top: calc(50% - 10px); }
</style>
