<script setup>
import { computed, ref, watchEffect } from 'vue';

// Tampil dengan titik ribuan (300.000), nilai yang disimpan tetap angka.
const model = defineModel({ type: [Number, String], default: '' });
const props = defineProps({ max: { type: [Number, String], default: undefined } });
const el = ref(null);
const teks = computed(() => (model.value === '' || model.value === null ? '' : Number(model.value).toLocaleString('id-ID')));

function ketik(event) {
    const angka = event.target.value.replace(/\D/g, '').slice(0, 12);
    model.value = angka === '' ? '' : Number(angka);
    event.target.value = teks.value;
}
watchEffect(() => {
    el.value?.setCustomValidity(props.max !== undefined && Number(model.value) > Number(props.max) ? `Maksimal ${Number(props.max).toLocaleString('id-ID')}` : '');
});
</script>

<template>
    <input ref="el" :value="teks" type="text" inputmode="numeric" class="min-h-10 rounded-md border bg-background px-3" @input="ketik" />
</template>
