<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import { computed } from 'vue';
import { periode, tanggal } from '@/lib/waktu';

// Input tanggal bawaan browser mengikuti bahasa browser (mis. 12/29/2026),
// jadi teks yang tampil diganti dengan format Indonesia.
const props = withDefaults(defineProps<{ type?: 'date' | 'month'; required?: boolean; min?: string }>(), {
    type: 'date',
    required: false,
    min: undefined,
});
const model = defineModel<string>({ required: true });

const teks = computed(() => (props.type === 'month' ? periode(model.value) : tanggal(model.value)));

function bukaPemilih(event: Event) {
    try {
        (event.target as HTMLInputElement).showPicker();
    } catch {
        // Browser lama: biarkan perilaku bawaan.
    }
}
</script>

<template>
    <span class="relative flex min-h-10 min-w-48 items-center justify-between gap-2 rounded-md border bg-background px-3 focus-within:ring-2 focus-within:ring-ring">
        <span :class="{ 'text-muted-foreground': !teks }">{{ teks || (type === 'month' ? 'Pilih bulan' : 'Pilih tanggal') }}</span>
        <CalendarDays class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
        <input v-model="model" :type="type" :required="required" :min="min" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" @click="bukaPemilih" />
    </span>
</template>
