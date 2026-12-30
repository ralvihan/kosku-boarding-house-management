<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useId } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';

defineProps<{
    href: string;
    kos: { name: string; city: string; photo_url: string | null; status: string; gender_type: string; rooms_count: number; occupied_count: number; alert_count: number };
    role: string;
}>();

const gradient = useId();
</script>

<template>
    <Link :href="href" class="folder">
        <div class="cover">
            <img v-if="kos.photo_url" :src="kos.photo_url" alt="" />
            <AppLogoIcon v-else class="logo" />
        </div>

        <!-- bingkai + folder dalam satu path, bagian foto dilubangi -->
        <svg class="shape" viewBox="0 0 412 400" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <radialGradient :id="gradient" gradientUnits="userSpaceOnUse" cx="412" cy="400" r="320">
                    <stop offset="0" stop-color="#d9623b" />
                    <stop offset="0.35" stop-color="#e4805c" />
                    <stop offset="1" stop-color="#fff" />
                </radialGradient>
            </defs>
            <path
                :fill="`url(#${gradient})`"
                fill-rule="evenodd"
                d="M40 0H372Q412 0 412 40V360Q412 400 372 400H40Q0 400 0 360V40Q0 0 40 0Z
                   M6 40Q6 6 40 6H372Q406 6 406 40V168Q406 148 386 148H246C232 148 228 144 216 126S200 108 186 108H26Q6 108 6 128Z"
            />
        </svg>

        <span v-if="kos.alert_count > 0" class="alert" :title="`${kos.alert_count} perlu tindakan`" :aria-label="`${kos.alert_count} perlu tindakan`">
            {{ kos.alert_count > 99 ? '99+' : kos.alert_count }}
        </span>
        <div class="top">
            <p>{{ role }}</p>
            <p>Kos {{ kos.gender_type }}</p>
            <StatusBadge v-if="kos.status !== 'verified'" :status="kos.status" />
        </div>

        <div class="title">
            <p class="place">{{ kos.city }}</p>
            <p class="name">{{ kos.name }}</p>
        </div>
        <div class="stats">
            <p><strong>{{ kos.rooms_count }}</strong> Kamar</p>
            <p><strong>{{ kos.occupied_count }}</strong> Terisi</p>
        </div>
    </Link>
</template>

<style scoped>
.folder { position: relative; display: block; width: 100%; aspect-ratio: 412 / 400; border-radius: 9.7% / 10%; color: #2f2a27; text-decoration: none; box-shadow: 0 10px 22px -10px rgb(160 70 30 / 0.45); transition: scale 0.12s, box-shadow 0.12s, translate 0.12s; }
.folder:hover { translate: 0 -3px; box-shadow: 0 18px 30px -12px rgb(160 70 30 / 0.5); }
.folder:active { scale: 0.96; translate: 0 0; box-shadow: 0 4px 10px -6px rgb(160 70 30 / 0.5); }
.folder:focus-visible { outline: 3px solid #d9623b; outline-offset: 3px; }
.folder p { margin: 0; }
.cover { position: absolute; inset: 1% 1% 52% 1%; display: flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 9% 9% 0 0 / 18% 18% 0 0; background: linear-gradient(135deg, #ff8a4c, #c4321a 60%, #3a1208); }
.cover img { width: 100%; height: 100%; object-fit: cover; }
.logo { width: 3rem; height: 3rem; opacity: 0.5; }
.shape { position: absolute; inset: 0; width: 100%; height: 100%; }
.alert { position: absolute; top: 0.9rem; left: 0.9rem; display: flex; min-width: 1.9rem; height: 1.9rem; align-items: center; justify-content: center; border-radius: 999px; background: #c23b3b; color: #fff; padding: 0 0.35rem; font-size: 0.8rem; font-weight: 600; }
.top { position: absolute; top: 1rem; right: 1.25rem; color: #fff; text-align: right; text-transform: capitalize; font-weight: 600; line-height: 1.25; text-shadow: 0 1px 6px rgb(0 0 0 / 0.7); }
.title { position: absolute; top: calc(27% + 0.75rem); right: 1.25rem; left: 1.25rem; }
.place { max-width: 45%; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-weight: 600; }
.name { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; margin-top: 0.75rem !important; color: #8a817b; }
.stats { position: absolute; right: 1.25rem; bottom: 1rem; left: 1.25rem; display: flex; justify-content: space-between; gap: 0.75rem; }
.stats strong { font-weight: 500; }
.stats p:last-child { color: #fff; }
</style>

