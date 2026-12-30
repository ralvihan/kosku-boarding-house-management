<script setup>
import Bintang from '@/components/kosku/Bintang.vue';
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import PhotoCarousel from './PhotoCarousel.vue'
import { jarakDariKamu } from '@/services/lokasi'
import { rupiah, genderLabel } from '@/services/format'

const props = defineProps({
  kos: { type: Object, required: true },
  fallback: { type: Array, default: () => [] }, // foto stok kalau kos belum punya foto
  distance: { type: String, default: '' },
  index: { type: Number, default: 0 },
})

const images = computed(() => (props.kos.photos?.length ? props.kos.photos : props.fallback))
const jarak = computed(() =>
  [jarakDariKamu(props.kos), props.distance.endsWith('kampus') ? props.distance : ''].filter(Boolean).join(' · '),
)
const alamat = computed(() => [props.kos.address, props.kos.district || props.kos.city].filter(Boolean).join(', '))
const size = computed(() => (props.kos.min_size > 0 ? `${Math.round(props.kos.min_size)} m²` : '-'))
</script>

<template>
  <article class="kc" :style="{ '--i': index }">
    <PhotoCarousel :images="images" :alt="kos.name" class="kc-media" style="--pc-dots-top: 64px; --pc-dots-bottom: auto">
      <span class="kc-tag">{{ genderLabel[kos.gender_type] || 'Campur' }}</span>
      <span class="kc-rate"><Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" /> {{ Number(kos.rating).toFixed(1) }}</span>
      <div class="kc-shade" aria-hidden="true"></div>

      <div class="kc-info">
        <Link :href="`/k/${kos.slug}`" class="kc-name">{{ kos.name }}</Link>
        <p class="kc-addr" :title="alamat">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" /><circle cx="12" cy="10" r="3" /></svg>
          <span>{{ alamat }}</span>
        </p>
        <p v-if="jarak" class="kc-dist">{{ jarak }}</p>
        <dl class="kc-stats">
          <div>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
            <dt>Tipe:</dt><dd>{{ genderLabel[kos.gender_type] || 'Campur' }}</dd>
          </div>
          <div>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8" /><path d="M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4" /><path d="M12 4v6" /><path d="M2 18h20" /></svg>
            <dt>Kosong:</dt><dd>{{ kos.available_rooms }}</dd>
          </div>
          <div>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z" /><path d="m14.5 12.5 2-2" /><path d="m11.5 9.5 2-2" /><path d="m8.5 6.5 2-2" /><path d="m17.5 15.5 2-2" /></svg>
            <dt>Luas:</dt><dd>{{ size }}</dd>
          </div>
        </dl>
        <div class="kc-foot">
          <span class="kc-price"><strong>{{ rupiah(kos.min_price) }}</strong><small>/bln</small></span>
          <Link :href="`/k/${kos.slug}`" class="kc-btn">Detail</Link>
        </div>
      </div>
    </PhotoCarousel>
  </article>
</template>

<style scoped>
.kc { position: relative; aspect-ratio: 4 / 5; min-height: 440px; overflow: hidden; border-radius: 30px; background: #1d1b19; color: #fff; box-shadow: 0 12px 34px rgba(29, 27, 25, .14); animation: kc-rise .6s ease both; animation-delay: calc(var(--i, 0) * .09s); font-family: var(--font-sans); }
@keyframes kc-rise { from { opacity: 0; transform: translate3d(0, 20px, 0); } to { opacity: 1; transform: none; } }
.kc-media { position: absolute; inset: 0; }
.kc-shade { position: absolute; z-index: 1; inset: 0; background: linear-gradient(180deg, rgba(0, 0, 0, 0) 38%, rgba(15, 20, 10, .55) 62%, rgba(15, 20, 10, .88) 100%); pointer-events: none; }

.kc-tag, .kc-rate { position: absolute; z-index: 3; top: 16px; padding: 6px 13px; border-radius: 999px; font-size: .7rem; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; }
.kc-tag { left: 16px; background: rgba(255, 255, 255, .92); color: #1d1b19; }
.kc-rate { right: 16px; background: #d9623b; color: #fff; }

.kc-info { grid-template-columns: minmax(0, 1fr); position: absolute; z-index: 2; left: 0; right: 0; bottom: 0; display: grid; gap: 10px; padding: 0 20px 20px; pointer-events: none; }
.kc-info > * { pointer-events: auto; }
.kc-name { display: block; overflow: hidden; color: #fff; font-size: 1.35rem; font-weight: 700; letter-spacing: -.02em; text-decoration: none; text-overflow: ellipsis; white-space: nowrap; }
.kc-name:hover { text-decoration: underline; text-underline-offset: 3px; }
.kc-addr { display: flex; align-items: flex-start; gap: 6px; margin: 0; color: rgba(255, 255, 255, .8); font-size: .78rem; line-height: 1.35; }
.kc-addr svg { flex-shrink: 0; margin-top: 1px; }
.kc-addr span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.kc-dist { margin: -4px 0 0 20px; color: #fff; font-size: .76rem; font-weight: 600; }

.kc-stats { display: grid; grid-template-columns: repeat(3, 1fr); margin: 4px 0 2px; padding: 0; }
.kc-stats > div { display: flex; align-items: center; justify-content: center; gap: 5px; padding: 4px 4px; color: rgba(255, 255, 255, .85); font-size: .74rem; white-space: nowrap; }
.kc-stats > div + div { border-left: 1px solid rgba(255, 255, 255, .22); }
.kc-stats svg { flex-shrink: 0; opacity: .85; }
.kc-stats dt { margin: 0; }
.kc-stats dd { margin: 0; color: #fff; font-weight: 700; }

.kc-foot { display: flex; align-items: center; gap: 10px; }
.kc-price { display: inline-flex; align-items: baseline; gap: 3px; padding: 0 20px; height: 52px; align-items: center; border-radius: 999px; background: rgba(255, 255, 255, .22); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); white-space: nowrap; }
.kc-price strong { font-size: .98rem; font-weight: 700; }
.kc-price small { color: rgba(255, 255, 255, .75); font-size: .72rem; }
.kc-btn { display: inline-flex; flex: 1; height: 52px; align-items: center; justify-content: center; border-radius: 999px; background: #fff; color: #1d1b19; font-size: .95rem; font-weight: 700; text-decoration: none; transition: transform .15s, background .15s; }
.kc-btn:hover { background: #fbe3d6; transform: translateY(-1px); }

@media (max-width: 900px) { .kc { min-height: 0; aspect-ratio: 4 / 5.2; } }
@media (prefers-reduced-motion: reduce) { .kc { animation: none; } }
</style>
