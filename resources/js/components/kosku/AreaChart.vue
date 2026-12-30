<script setup lang="ts">
import { computed, ref } from 'vue';

const props = defineProps<{ format?: (n: number) => string; panjang?: string[]; labels: string[]; series: Array<{ name: string; color: string; values: number[] }> }>();
const hover = ref<number | null>(null);

// Batas atas dibulatkan supaya angka sumbu enak dibaca.
const max = computed(() => {
    const top = Math.max(...props.series.flatMap((s) => s.values), 0) || 100000;
    const step = Math.max(1, 10 ** Math.floor(Math.log10(top / 4)));
    return Math.ceil(top / 4 / step) * step * 4;
});
const ticks = computed(() => [4, 3, 2, 1, 0].map((i) => (max.value / 4) * i));
const short = (v: number) => (v >= 1e6 ? `${+(v / 1e6).toFixed(1)}jt` : v >= 1e3 ? `${Math.round(v / 1e3)}rb` : String(v));
const rupiah = (v: number) => `Rp${v.toLocaleString('id-ID')}`;

const x = (i: number) => (props.labels.length < 2 ? 300 : (i / (props.labels.length - 1)) * 600);
const y = (v: number) => 200 - (v / max.value) * 200;
const path = (values: number[]) =>
    values.map((v, i) => (i === 0 ? `M${x(i)},${y(v)}` : `C${(x(i - 1) + x(i)) / 2},${y(values[i - 1])} ${(x(i - 1) + x(i)) / 2},${y(v)} ${x(i)},${y(v)}`)).join(' ');
const tip = ref({ x: 0, y: 0, flip: false });
function track(event: MouseEvent) {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const px = event.clientX - box.left;
    const last = props.labels.length - 1;
    hover.value = Math.min(last, Math.max(0, Math.round((px / box.width) * last)));
    tip.value = { x: px, y: event.clientY - box.top, flip: px > box.width / 2 };
}
function focusAt(i: number, event: FocusEvent) {
    const plot = (event.target as HTMLElement).closest('[data-plot]') as HTMLElement;
    hover.value = i;
    tip.value = { x: (x(i) / 600) * plot.clientWidth, y: 16, flip: x(i) > 300 };
}
const shown = (i: number) => props.labels.length <= 8 || i % 5 === 0;
</script>

<template>
    <div class="flex min-h-56 flex-1 gap-3 text-xs text-muted-foreground">
        <div class="mb-6 flex flex-col justify-between text-right">
            <span v-for="tick in ticks" :key="tick" class="-my-2">{{ short(tick) }}</span>
        </div>
        <div class="flex min-w-0 flex-1 flex-col">
            <div data-plot class="relative flex-1" @mousemove="track" @mouseleave="hover = null">
                <svg viewBox="0 0 600 200" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible" role="img" :aria-label="series.map((s) => s.name).join(' dan ')">
                    <line v-for="i in 5" :key="i" x1="0" x2="600" :y1="(i - 1) * 50" :y2="(i - 1) * 50" class="stroke-border" vector-effect="non-scaling-stroke" />
                    <g v-for="s in series" :key="s.name">
                        <path :d="`${path(s.values)} L${x(s.values.length - 1)},200 L${x(0)},200 Z`" :fill="s.color" opacity="0.14" />
                        <path :d="path(s.values)" fill="none" :stroke="s.color" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                    </g>
                </svg>
                <div class="absolute inset-0 flex justify-between">
                    <button v-for="(label, i) in labels" :key="label" type="button" class="h-full w-4 cursor-default" :aria-label="`${label}: ${series.map((s) => `${s.name} ${rupiah(s.values[i])}`).join(', ')}`" @focus="focusAt(i, $event)" @blur="hover = null" />
                </div>
                <div v-if="hover !== null" :style="{ left: `${tip.x}px`, top: `${tip.y}px`, transform: `translate(${tip.flip ? 'calc(-100% - 12px)' : '12px'}, -50%)` }" class="pointer-events-none absolute z-10 rounded-lg border bg-card px-3 py-2 whitespace-nowrap shadow-sm">
                    <strong class="text-foreground">{{ panjang?.[hover] ?? labels[hover] }}</strong>
                    <p v-for="s in series" :key="s.name">{{ s.name }}: {{ (format ?? rupiah)(s.values[hover]) }}</p>
                </div>
            </div>
            <div class="relative mt-2 h-4">
                <template v-for="(label, i) in labels" :key="label">
                    <span v-if="shown(i)" class="absolute whitespace-nowrap" :style="{ left: `${x(i) / 6}%`, transform: `translateX(-${x(i) / 6}%)` }">{{ label }}</span>
                </template>
            </div>
        </div>
    </div>
</template>


