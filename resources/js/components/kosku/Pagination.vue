<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{ modelValue: number; total: number }>();
const emit = defineEmits<{ 'update:modelValue': [value: number] }>();

const items = computed(() => {
    const total = props.total;
    const pages = [...new Set([1, 2, 3, props.modelValue, total - 2, total - 1, total])]
        .filter((n) => n >= 1 && n <= total)
        .sort((a, b) => a - b);

    return pages.reduce<Array<number | string>>((result, n, i) => {
        const gap = i ? n - pages[i - 1] : 1;

        if (gap === 2) result.push(n - 1);
        if (gap > 2) result.push(`jeda-${n}`);
        result.push(n);

        return result;
    }, []);
});

const kotak = 'inline-flex size-10 items-center justify-center rounded-xl text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-40';
const biasa = 'bg-muted text-foreground hover:brightness-95';
</script>

<template>
    <nav v-if="total > 1" aria-label="Halaman tabel" class="mt-4 flex flex-wrap items-center justify-end gap-1.5">
        <button type="button" :class="[kotak, biasa]" :disabled="modelValue <= 1" aria-label="Halaman sebelumnya" @click="emit('update:modelValue', modelValue - 1)">
            <ChevronLeft class="size-4" aria-hidden="true" />
        </button>
        <template v-for="item in items" :key="item">
            <button
                v-if="typeof item === 'number'"
                type="button"
                :class="[kotak, item === modelValue ? 'bg-primary text-primary-foreground' : biasa]"
                :aria-current="item === modelValue ? 'page' : undefined"
                :aria-label="`Halaman ${item}`"
                @click="emit('update:modelValue', item)"
            >
                {{ item }}
            </button>
            <span v-else class="px-1 text-sm text-muted-foreground" aria-hidden="true">…</span>
        </template>
        <button type="button" :class="[kotak, biasa]" :disabled="modelValue >= total" aria-label="Halaman berikutnya" @click="emit('update:modelValue', modelValue + 1)">
            <ChevronRight class="size-4" aria-hidden="true" />
        </button>
    </nav>
</template>
