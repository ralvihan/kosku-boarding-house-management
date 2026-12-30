<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { computed, ref } from 'vue';
import PaymentLogo from '@/components/kosku/PaymentLogo.vue';
import type { Method } from '@/components/kosku/PaymentMethodsAdmin.vue';
import { rupiah } from '@/services/format';

const props = defineProps<{ methods: Method[]; modelValue: string; amount: number }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const dipilih = computed(() => props.methods.find((m) => m.code === props.modelValue));
const tersalin = ref('');

async function salin(kunci: string, nilai: string) {
    await navigator.clipboard.writeText(nilai);
    tersalin.value = kunci;
    window.setTimeout(() => (tersalin.value = ''), 1500);
}
</script>

<template>
    <div class="space-y-4">
        <fieldset class="space-y-2">
            <legend class="mb-2 font-medium">1. Pilih metode pembayaran</legend>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <label
                    v-for="method in methods"
                    :key="method.code"
                    class="flex cursor-pointer items-center gap-3 rounded-xl border p-3"
                    :class="{ 'border-primary bg-primary/5': modelValue === method.code }"
                >
                    <input type="radio" name="method" class="accent-primary" :value="method.code" :checked="modelValue === method.code" @change="emit('update:modelValue', method.code)" />
                    <PaymentLogo :src="method.logo" :name="method.name" />
                    <span class="text-sm font-semibold">{{ method.name }}</span>
                </label>
            </div>
        </fieldset>
        <div v-if="dipilih" class="space-y-3 rounded-xl bg-muted p-4">
            <p class="font-medium">2. Transfer ke {{ dipilih.name }} a.n. {{ dipilih.account_name }}</p>
            <div
                v-for="[kunci, label, tampil, nilai] in [
                    ['nomor', dipilih.kind === 'bank' ? 'Nomor rekening' : 'Nomor HP', dipilih.account_number, dipilih.account_number],
                    ['nominal', 'Nominal', rupiah(amount), String(amount)],
                ]"
                :key="kunci"
                class="flex items-center justify-between gap-3 rounded-lg border bg-card p-3"
            >
                <div class="min-w-0">
                    <p class="text-xs text-muted-foreground">{{ label }}</p>
                    <p class="text-lg font-semibold break-all">{{ tampil }}</p>
                </div>
                <button type="button" class="icon-action" :aria-label="`Salin ${label}`" :title="`Salin ${label}`" @click="salin(kunci, nilai)">
                    <Check v-if="tersalin === kunci" class="size-4" />
                    <Copy v-else class="size-4" />
                </button>
            </div>
        </div>
    </div>
</template>
