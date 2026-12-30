<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const today = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
</script>

<template>
    <div>
        <h2 class="text-xl">Selamat datang, <strong>{{ (page.props.auth as any).user.name }}</strong></h2>
        <p class="text-sm text-muted-foreground">{{ today }}</p>
    </div>
</template>
