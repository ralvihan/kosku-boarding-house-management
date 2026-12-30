<script setup lang="ts">
import { Check, Info, TriangleAlert, X } from '@lucide/vue';
import { dismiss, toasts } from '@/lib/toast';

const icons = { good: Check, bad: X, warn: TriangleAlert, info: Info };
const titles = { good: 'Berhasil', bad: 'Gagal', warn: 'Peringatan', info: 'Informasi' };
</script>

<template>
    <Teleport to="body">
        <div class="host">
            <div v-for="item in toasts" :key="item.id" class="toast" :class="item.tone" :role="item.tone === 'bad' ? 'alert' : 'status'">
                <span class="th-ikon"><component :is="icons[item.tone]" class="size-4" :stroke-width="3" /></span>
                <div class="min-w-0 flex-1">
                    <p class="judul">{{ titles[item.tone] }}</p>
                    <p class="isi">{{ item.text }}</p>
                </div>
                <button type="button" aria-label="Tutup" @click="dismiss(item.id)"><X class="size-4" /></button>
                <span class="th-jalur"><span class="th-bar" @animationend="dismiss(item.id)" /></span>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.host { position: fixed; top: 16px; left: 50%; transform: translateX(-50%); z-index: 100; display: grid; gap: 10px; width: min(420px, calc(100vw - 32px)); }
.toast { position: relative; overflow: hidden; --dasar: #fff; --teks: #1f2328; --redup: #5b616b; display: flex; align-items: center; gap: 12px; padding: 12px 18px 14px 12px; border-radius: 999px; background: linear-gradient(90deg, color-mix(in srgb, var(--c) 18%, var(--dasar)), color-mix(in srgb, var(--c) 6%, var(--dasar))); border: 1px solid color-mix(in srgb, var(--c) 30%, var(--dasar)); box-shadow: 0 10px 28px rgb(0 0 0 / .1); pointer-events: auto; }
:global(.dark .toast) { --dasar: #1c1c1e; --teks: #f2f2f2; --redup: #b9bcc2; }
.good { --c: #22b57a; }
.bad { --c: #ee5445; }
.warn { --c: #f5961d; }
.info { --c: #2f7de1; }
.th-ikon { display: grid; place-items: center; flex-shrink: 0; width: 36px; height: 36px; border-radius: 50%; background: var(--c); color: #fff; }
.judul { font-size: .875rem; font-weight: 700; color: var(--teks); }
.isi { font-size: .8125rem; line-height: 1.35; color: var(--redup); }
button { color: var(--redup); }
.th-jalur { position: absolute; left: 0; right: 0; bottom: 0; height: 4px; background: #d1d5db; }
.th-bar { display: block; height: 100%; background: #2f7de1; transform-origin: left; animation: habis 5s linear forwards; }
.toast:hover .th-bar { animation-play-state: paused; }
@keyframes habis { to { transform: scaleX(0); } }
</style>
