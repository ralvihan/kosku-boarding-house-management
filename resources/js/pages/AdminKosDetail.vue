<script setup lang="ts">
import { BedDouble, ImageOff, ScrollText, Sparkles } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import { tanggal } from '@/lib/waktu';
import Flash from '@/components/kosku/Flash.vue';
import { rupiah } from '@/services/format';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PhotoCarousel from '@/components/kosku/PhotoCarousel.vue';
import AdminNav from '@/components/AdminNav.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import { periodOf, rentalPeriods } from '@/lib/kosForm';
import { sessionApi as api } from '@/services/sessionApi';

type Person = { id?: number; name: string; email: string; phone: string | null; role?: string };
type RoomType = { id: number; name: string; size_m2: string | null; rooms: number; price_daily: number | null; price_weekly: number | null; price_monthly: number; price_yearly: number | null; occupied: number };

const props = defineProps<{
    kos: {
        id: number; name: string; status: string; status_note: string | null; deactivation_requested_at: string | null; deactivation_reason: string | null; is_listed: boolean; gender_type: string; description: string | null;
        address: string; village: string | null; district: string | null; city: string; postal_code: string | null;
        contact_phone: string | null; latitude: number | null; longitude: number | null;
        facilities: string[]; rules: string[]; rental_periods: string[]; created_at: string;
        applicant: (Person & { request_id: number; request_status: string; review_note: string | null }) | null;
        members: Person[];
        photos: Array<{ id: number; url: string }>;
        room_types: RoomType[];
    };
}>();

const busy = ref(false);
const error = ref('');
const action = ref<'suspended' | 'inactive' | null>(null);
const reason = ref('');
const rejection = ref('');
const note = ref('');
const message = ref('');

async function decide(approve: boolean) {
    if (!approve && !note.value.trim()) {
        error.value = 'Isi alasan penolakan dulu.';
        return;
    }
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/admin/kos-requests/${props.kos.applicant!.request_id}/decide`, { approve, note: note.value });
        message.value = approve ? `${props.kos.name} disetujui. Pemohon sekarang menjadi pemilik kos.` : `${props.kos.name} ditolak.`;
        router.reload();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Pengajuan kos gagal diputuskan.';
    } finally {
        busy.value = false;
    }
}
const card = 'rounded-xl border bg-card p-5';
const genders: Record<string, string> = { putra: 'Putra', putri: 'Putri', campur: 'Campur' };

async function setStatus(status: 'verified' | 'suspended' | 'inactive') {
    if (status !== 'verified' && !reason.value.trim()) {
        error.value = 'Isi alasannya dulu.';
        return;
    }
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/admin/kos/${props.kos.id}/status`, { status, note: status === 'verified' ? null : reason.value.trim() });
        action.value = null;
        reason.value = '';
        router.reload();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Status tidak dapat diubah. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

async function decideDeactivation(approve: boolean) {
    busy.value = true;
    error.value = '';
    try {
        await api.post(`/admin/kos/${props.kos.id}/deactivation`, { approve, note: approve ? null : rejection.value.trim() });
        rejection.value = '';
        router.reload();
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Pengajuan tidak dapat diputuskan.';
    } finally {
        busy.value = false;
    }
}

const induk = computed(() => {
    if (props.kos.status === 'pending') return { href: '/admin/property-applications', label: 'Pengajuan baru' };
    if (['rejected', 'inactive'].includes(props.kos.status)) return { href: '/admin/properties/history', label: 'Riwayat kos' };
    return { href: '/admin/properties', label: 'Kos terdaftar' };
});
const statistik = computed(() => {
    const total = props.kos.room_types.reduce((n, t) => n + Number(t.rooms), 0);
    const terisi = props.kos.room_types.reduce((n, t) => n + Number(t.occupied), 0);
    return [
        { label: 'Total kamar', nilai: total },
        { label: 'Kamar terisi', nilai: terisi },
        { label: 'Kamar belum terisi', nilai: total - terisi },
    ];
});
const periods = computed(() => rentalPeriods.filter((p) => props.kos.rental_periods.includes(p.value)));
const info = computed(() => [
    ['Jenis', genders[props.kos.gender_type]],
    ['Periode sewa', props.kos.rental_periods.map((p) => periodOf(p).label).join(', ')],
    ['Alamat', props.kos.address],
    ['Kelurahan', props.kos.village || '-'],
    ['Kecamatan', props.kos.district || '-'],
    ['Kota', props.kos.city],
    ['Kode pos', props.kos.postal_code || '-'],
    ['Kontak', props.kos.contact_phone || '-'],
    ['Terdaftar', tanggal(props.kos.created_at)],
]);
</script>

<template>
    <Head :title="kos.name" />

    <main class="mx-auto w-full max-w-none space-y-4 p-4 md:p-8">
        <Jejak :href="induk.href" :jejak="[{ label: induk.label, href: induk.href }, { label: kos.name }]" />
        <AdminNav />
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-2xl font-semibold">{{ kos.name }}</h2>
                <StatusBadge :status="kos.deactivation_requested_at ? 'deactivation' : kos.status" />
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <button v-if="['suspended', 'inactive'].includes(kos.status)" type="button" :disabled="busy" class="rounded-full bg-primary px-4 py-2 text-primary-foreground" @click="setStatus('verified')">Aktifkan lagi</button>
                <button v-if="kos.status === 'verified'" type="button" class="rounded-full border px-4 py-2" @click="action = 'suspended'">Tangguhkan kos</button>
                <button v-if="['verified', 'suspended'].includes(kos.status) && !kos.deactivation_requested_at" type="button" class="rounded-full border border-destructive px-4 py-2 text-destructive" @click="action = 'inactive'">Nonaktifkan kos</button>
            </div>
        </header>
        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <section v-if="kos.deactivation_requested_at" :class="card" class="space-y-3 border-primary!">
            <h3 class="font-semibold">Pemilik mengajukan penonaktifan</h3>
            <p class="text-sm break-words">Alasan: {{ kos.deactivation_reason }}</p>
            <p v-if="statistik[1].nilai" class="text-sm text-destructive">Masih ada {{ statistik[1].nilai }} kamar terisi.</p>
            <label class="grid gap-1 text-sm font-medium">
                Alasan kalau ditolak
                <textarea v-model="rejection" maxlength="255" rows="2" class="rounded-xl border-2! border-input! bg-card! p-3 font-normal" placeholder="Wajib diisi untuk menolak"></textarea>
            </label>
            <div class="flex flex-wrap justify-end gap-2 text-sm">
                <button type="button" :disabled="busy || !rejection.trim()" class="rounded-full border px-4 py-2 disabled:opacity-50" @click="decideDeactivation(false)">Tolak pengajuan</button>
                <button type="button" :disabled="busy" class="rounded-full bg-destructive px-4 py-2 text-white disabled:opacity-50" @click="decideDeactivation(true)">Setujui dan nonaktifkan</button>
            </div>
        </section>

        <section v-if="action" :class="card" class="space-y-3">
            <label class="grid gap-1 text-sm font-medium">
                {{ action === 'inactive' ? 'Alasan penonaktifan' : 'Alasan penangguhan' }}
                <textarea v-model="reason" maxlength="255" rows="3" class="rounded-xl border-2! border-input! bg-card! p-3 font-normal" placeholder="Alasan ini akan dilihat pemilik kos"></textarea>
            </label>
            <p class="text-sm text-muted-foreground">Kos akan hilang dari pencarian.</p>
            <div class="flex flex-wrap justify-end gap-2 text-sm">
                <button type="button" class="rounded-full border px-4 py-2" @click="action = null">Batal</button>
                <button type="button" :disabled="busy || !reason.trim()" class="rounded-full bg-destructive px-4 py-2 text-white disabled:opacity-50" @click="setStatus(action)">{{ action === 'inactive' ? 'Nonaktifkan' : 'Tangguhkan' }}</button>
            </div>
        </section>

        <p v-if="kos.status_note" class="rounded-xl border border-destructive bg-card p-4 text-sm break-words"><strong>Alasan:</strong> {{ kos.status_note }}</p>

        <div v-if="kos.photos.length" class="mx-auto w-full max-w-4xl">
            <PhotoCarousel :images="kos.photos.map((p) => p.url)" :alt="`Foto ${kos.name}`" arrows below />
        </div>
        <div v-else class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"><DataKosong :ikon="ImageOff">Belum ada foto.</DataKosong></div>

        <div class="grid gap-4 lg:grid-cols-6">
            <article v-for="s in statistik" :key="s.label" :class="card" class="lg:col-span-2">
                <p class="text-sm text-muted-foreground">{{ s.label }}</p>
                <p class="mt-1 text-4xl font-bold">{{ s.nilai }}</p>
            </article>

            <section :class="card" class="lg:col-span-4 lg:row-span-2">
                <h3 class="font-semibold">Informasi kos</h3>
                <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-2">
                    <div v-for="[label, nilai] in info" :key="label">
                        <dt class="text-muted-foreground">{{ label }}</dt>
                        <dd class="break-words">{{ nilai }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Koordinat</dt>
                        <dd><a v-if="kos.latitude !== null" class="underline" target="_blank" rel="noopener" :href="`https://www.openstreetmap.org/?mlat=${kos.latitude}&mlon=${kos.longitude}#map=18/${kos.latitude}/${kos.longitude}`">{{ kos.latitude }}, {{ kos.longitude }}</a><span v-else>-</span></dd>
                    </div>
                </dl>
                <p v-if="kos.description" class="mt-4 border-t pt-4 text-sm break-words">{{ kos.description }}</p>
            </section>

            <section :class="card" class="lg:col-span-2">
                <h3 class="font-semibold">Pemilik dan pengelola</h3>
                <ul class="mt-3 space-y-3 text-sm break-words">
                    <li v-for="person in kos.members" :key="person.id">
                        <strong>{{ person.name }}</strong> ({{ person.role === 'owner' ? 'Pemilik' : 'Pengelola' }})
                        <p class="text-muted-foreground">{{ person.email }}<span v-if="person.phone">, {{ person.phone }}</span></p>
                    </li>
                    <li v-if="!kos.members.length && kos.applicant">
                        <strong>{{ kos.applicant.name }}</strong> (Pemohon)
                        <p class="text-muted-foreground">{{ kos.applicant.email }}</p>
                    </li>
                </ul>
                <p v-if="kos.applicant?.review_note" class="mt-3 text-sm">Catatan peninjauan: {{ kos.applicant.review_note }}</p>
            </section>

            <section :class="card" class="lg:col-span-2">
                <h3 class="font-semibold">Fasilitas</h3>
                <div v-if="!kos.facilities.length" class="mt-2 text-sm text-muted-foreground"><DataKosong :ikon="Sparkles">Belum diisi.</DataKosong></div>
                <ul class="mt-3 flex flex-wrap gap-2">
                    <li v-for="item in kos.facilities" :key="item" class="rounded-full bg-muted px-3 py-1 text-sm">{{ item }}</li>
                </ul>
            </section>

            <section :class="card" class="lg:col-span-6">
                <h3 class="font-semibold">Peraturan</h3>
                <div v-if="!kos.rules.length" class="mt-2 text-sm text-muted-foreground"><DataKosong :ikon="ScrollText">Belum diisi.</DataKosong></div>
                <ul class="mt-2 list-inside list-disc text-sm"><li v-for="rule in kos.rules" :key="rule">{{ rule }}</li></ul>
            </section>
        </div>

        <section :class="card">
            <h3 class="font-semibold">Tipe kamar</h3>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Tipe</th>
                            <th class="mid p-2">Ukuran</th>
                            <th class="mid p-2">Terisi</th>
                            <th v-for="period in periods" :key="period.value" class="p-2">Per {{ period.unit }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="type in kos.room_types" :key="type.id" class="border-b last:border-0">
                            <td class="p-2 font-semibold">{{ type.name }}</td>
                            <td class="mid p-2">{{ type.size_m2 ? `${type.size_m2} m²` : '-' }}</td>
                            <td class="mid p-2">{{ type.occupied }} dari {{ type.rooms }} kamar</td>
                            <td v-for="period in periods" :key="period.value" class="p-2">{{ type[period.price] ? rupiah(type[period.price]!) : '-' }}</td>
                        </tr>
                        <tr v-if="!kos.room_types.length">
                            <td :colspan="3 + periods.length" class="p-4 text-center text-muted-foreground"><DataKosong :ikon="BedDouble">Belum ada tipe kamar.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="kos.applicant?.request_status === 'pending'" :class="card" class="space-y-3">
            <h3 class="font-semibold">Keputusan pengajuan</h3>
            <label class="grid gap-1 text-sm font-medium">
                Catatan untuk pemohon
                <textarea v-model="note" maxlength="255" rows="3" class="rounded-xl border-2! border-input! bg-card! p-3 font-normal" placeholder="Wajib diisi kalau menolak, opsional kalau menyetujui"></textarea>
            </label>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" :disabled="busy" class="rounded-full border border-destructive px-5 py-2 text-sm font-semibold text-destructive disabled:opacity-50" @click="decide(false)">Tolak pengajuan</button>
                <button type="button" :disabled="busy" class="rounded-full bg-primary px-5 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50" @click="decide(true)">Setujui & jadikan pemilik</button>
            </div>
        </section>
    </main>
</template>
