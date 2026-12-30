<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PublicPage from '@/components/kosku/PublicPage.vue';
import { dokumen } from '@/content/legal';

const props = defineProps<{ halaman: keyof typeof dokumen }>();
const isi = computed(() => dokumen[props.halaman]);
const lain = computed(() => Object.entries(dokumen).filter(([id]) => id !== props.halaman));
const aktif = ref('pendahuluan');

function tandai() {
    const bagian = isi.value.bagian;
    const diDasar = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
    const lewat = bagian.filter((b) => (document.getElementById(b.id)?.getBoundingClientRect().top ?? Infinity) <= 140);
    aktif.value = (diDasar ? bagian.at(-1) : lewat.at(-1) ?? bagian[0])!.id;
}

function buka(id: string) {
    aktif.value = id;
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}

watch(() => props.halaman, () => (aktif.value = 'pendahuluan'));
onMounted(() => window.addEventListener('scroll', tandai, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('scroll', tandai));
</script>

<template>
    <Head :title="isi.judul" />
    <PublicPage>
            <div class="grid gap-8 md:grid-cols-[220px_minmax(0,1fr)]">
                <aside class="self-start md:sticky md:top-6">
                    <h2 class="mb-3 font-semibold">Daftar isi</h2>
                    <nav aria-label="Daftar isi" class="space-y-1">
                        <button
                            v-for="bagian in isi.bagian"
                            :key="bagian.id"
                            type="button"
                            class="block w-full rounded-xl px-4 py-2 text-left text-sm font-medium"
                            :class="aktif === bagian.id ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                            @click="buka(bagian.id)"
                        >
                            {{ bagian.judul }}
                        </button>
                    </nav>
                    <div class="mt-4 space-y-2 border-t px-4 pt-4">
                        <Link v-for="[id, item] in lain" :key="id" :href="item.href" class="block text-sm underline">{{ item.judul }}</Link>
                    </div>
                </aside>
                <article>
                    <h1 class="text-3xl font-bold">{{ isi.judul }}</h1>
                    <p class="mt-1 text-xs text-muted-foreground">Terakhir diperbarui: {{ isi.diperbarui }}</p>
                    <section v-for="bagian in isi.bagian" :id="bagian.id" :key="bagian.id" class="mt-8 scroll-mt-6">
                        <h2 class="text-lg font-semibold">{{ bagian.judul }}</h2>
                        <p v-for="paragraf in bagian.isi" :key="paragraf" class="mt-3 text-sm leading-7 text-muted-foreground">{{ paragraf }}</p>
                        <ul v-if="bagian.poin" class="mt-3 list-disc space-y-1 pl-5 text-sm leading-7 text-muted-foreground">
                            <li v-for="poin in bagian.poin" :key="poin">{{ poin }}</li>
                        </ul>
                    </section>
                </article>
            </div>
    </PublicPage>
</template>
