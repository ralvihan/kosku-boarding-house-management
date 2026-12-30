<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { kategori } from '@/content/faq';

defineProps<{ judul: string }>();

const aktif = ref(kategori[0].id);
const dipilih = computed(() => kategori.find((k) => k.id === aktif.value) ?? kategori[0]);

function pilih(id: string) {
    aktif.value = id;
    window.history.replaceState(window.history.state, '', `#${id}`);
}

onMounted(() => {
    const id = window.location.hash.slice(1);
    if (kategori.some((k) => k.id === id)) aktif.value = id;
});
</script>

<template>
    <div>
        <h1 class="mb-6 text-3xl font-bold">{{ judul }}</h1>
        <div class="grid gap-8 md:grid-cols-[240px_minmax(0,1fr)]">
            <aside class="self-start md:sticky md:top-6">
                <h2 class="mb-3 font-semibold">Daftar isi</h2>
                <nav aria-label="Daftar isi" class="space-y-1">
                    <button
                        v-for="item in kategori"
                        :key="item.id"
                        type="button"
                        class="block w-full rounded-xl px-4 py-3 text-left text-sm font-medium"
                        :class="aktif === item.id ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        @click="pilih(item.id)"
                    >
                        {{ item.judul }}
                    </button>
                </nav>
                <slot name="bawah" />
            </aside>
            <section>
                <h2 class="mb-4 text-xl font-semibold">{{ dipilih.judul }}</h2>
                <div class="overflow-hidden rounded-2xl border bg-card">
                    <details v-for="([tanya, jawab], i) in dipilih.tanya" :key="`${dipilih.id}-${i}`" class="group">
                        <summary class="flex cursor-pointer list-none items-center gap-4 px-5 py-4 [&::-webkit-details-marker]:hidden">
                            <span class="w-8 shrink-0 font-semibold">Q<sub>{{ i + 1 }}</sub></span>
                            <span class="min-w-0 flex-1 text-sm font-semibold">{{ tanya }}</span>
                            <ChevronDown class="size-4 shrink-0 text-muted-foreground transition group-open:rotate-180" aria-hidden="true" />
                        </summary>
                        <p class="bg-[#faf9f7] py-5 pr-5 pl-17 text-sm leading-7 dark:bg-white/5">{{ jawab }}</p>
                    </details>
                </div>
            </section>
        </div>
    </div>
</template>
