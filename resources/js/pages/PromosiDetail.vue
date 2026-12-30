<script setup lang="ts">
import Jejak from '@/components/Jejak.vue';
import Grafik from '@/components/Grafik.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Flash from '@/components/kosku/Flash.vue';
import ProofPreview from '@/components/kosku/ProofPreview.vue';
import { sessionApi as api } from '@/services/sessionApi';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import { rupiah } from '@/services/format';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { keDate } from '@/lib/waktu';

type Pengaju = {
    name: string; email: string; phone: string | null; avatar_url: string | null; joined_at: string | null;
    kos_id: number; kos_name: string; address: string; contact_phone: string | null; is_listed: boolean; rooms: number; residents: number;
};
type Promosi = {
    id: number; has_proof?: boolean; method?: string | null; decided_at?: string | null; status: string; amount: number; duration_days: number; note: string | null; created_at: string; expires_at: string | null;
    views: number; clicks: number; today_views: number; today_clicks: number;
    is_active?: boolean; is_paused?: boolean; package_title?: string | null;
};
const props = defineProps<{ kosId?: number; kosName?: string; pengaju?: Pengaju; promosi: Promosi; harian: { label: string; a: number; b: number; tanggal: string }[] }>();

const bisaPutuskan = computed(() => !!props.pengaju && props.promosi.status === 'pending');
const catatan = ref('');
const sibuk = ref(false);
const error = ref('');

async function putuskan(approve: boolean) {
    sibuk.value = true;
    error.value = '';
    try {
        await api.post(`/admin/promotions/${props.promosi.id}/decide`, { approve, note: catatan.value });
        router.visit('/admin/promotions');
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Pengajuan promosi tidak dapat diputuskan.';
    } finally {
        sibuk.value = false;
    }
}

async function jeda(paused: boolean) {
    sibuk.value = true;
    error.value = '';
    try {
        await api.post(`/admin/promotions/${props.promosi.id}/pause`, { paused });
        router.reload();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Promosi tidak dapat diubah.';
    } finally {
        sibuk.value = false;
    }
}

const waktu = (nilai: string | null) => (nilai ? keDate(nilai).toLocaleString('id-ID', { dateStyle: 'long', timeStyle: 'short' }) : '-');
const persen = (klik: number, tayang: number) => `${tayang ? ((klik / tayang) * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) : 0}%`;
const kartu = computed(() => {
    const p = props.promosi;
    const tayang = p.status === 'approved';
    return [
        ['Total tayangan', tayang ? p.views : 0], ['Total klik', tayang ? p.clicks : 0],
        ['Tayangan hari ini', tayang ? p.today_views : 0], ['Klik hari ini', tayang ? p.today_clicks : 0],
        ['Rasio klik', tayang ? persen(p.clicks, p.views) : '0%'], ['Nominal', rupiah(p.amount)],
        ['Durasi', `${p.duration_days} hari`], ['Biaya per klik', tayang && p.clicks ? rupiah(Math.round(p.amount / p.clicks)) : '-'],
    ];
});
const profil = computed<[string, string | number][]>(() => {
    const p = props.pengaju;
    if (!p) return [];

    return [
        ['Email', p.email], ['Nomor HP', p.phone || '-'], ['Bergabung', waktu(p.joined_at)],
        ['Nama kos', p.kos_name], ['Alamat kos', p.address || '-'], ['Kontak kos', p.contact_phone || '-'],
        ['Status tayang', p.is_listed ? 'Ditayangkan' : 'Tidak ditayangkan'], ['Jumlah kamar', p.rooms], ['Penghuni aktif', p.residents],
    ];
});
</script>

<template>
    <Head title="Detail promosi" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="kosId ? `/properties/${kosId}/promotion/history` : promosi.status === 'pending' ? '/admin/promotions' : '/admin/promotions/history'" :jejak="[{ label: `Promosi ${kosName ?? $page.props.currentKos?.name ?? ''}` }]" />
        <Flash v-model="error" tone="bad" />
        <section v-if="pengaju" class="space-y-4 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <UserIdentity :name="pengaju.name" :avatar-url="pengaju.avatar_url ?? ''" />
                <div class="flex flex-wrap gap-2">
                    <a v-if="promosi.has_proof && !bisaPutuskan" :href="`/api/admin/promotions/${promosi.id}/proof`" target="_blank" rel="noopener" class="rounded-full border px-4 py-2 text-sm font-medium hover:bg-muted">Lihat bukti transfer</a>
                    <button v-if="promosi.is_active" type="button" :disabled="sibuk" class="rounded-full border border-destructive px-4 py-2 text-sm font-medium text-destructive" @click="jeda(true)">Nonaktifkan</button>
                    <button v-else-if="promosi.is_paused" type="button" :disabled="sibuk" class="rounded-full border px-4 py-2 text-sm font-medium" @click="jeda(false)">Aktifkan lagi</button>
                    <Link :href="`/admin/properties/${pengaju.kos_id}`" class="rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">Lihat detail kos</Link>
                </div>
            </div>
            <dl class="grid gap-4 border-t pt-4 text-sm sm:grid-cols-3">
                <div v-for="[label, nilai] in profil" :key="label">
                    <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                    <dd class="mt-1 break-words">{{ nilai }}</dd>
                </div>
            </dl>
        </section>
        <div v-if="!bisaPutuskan" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article v-for="[label, nilai] in kartu" :key="String(label)" class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">{{ label }}</p>
                <p class="mt-1 text-2xl font-semibold break-words">{{ nilai }}</p>
            </article>
        </div>
        <section class="rounded-xl border bg-card p-5">
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                <div v-if="bisaPutuskan"><dt class="text-xs text-muted-foreground">Nominal</dt><dd class="mt-1">{{ rupiah(promosi.amount) }}</dd></div>
                <div v-if="bisaPutuskan"><dt class="text-xs text-muted-foreground">Durasi</dt><dd class="mt-1">{{ promosi.duration_days }} hari</dd></div>
                <div v-if="promosi.package_title"><dt class="text-xs text-muted-foreground">Paket</dt><dd class="mt-1">{{ promosi.package_title }}</dd></div>
                <div><dt class="text-xs text-muted-foreground">Metode bayar</dt><dd class="mt-1">{{ promosi.method ?? '-' }}</dd></div>
                <div><dt class="text-xs text-muted-foreground">Status</dt><dd class="mt-1"><span v-if="promosi.is_paused" class="badge bad">Dinonaktifkan</span><StatusBadge v-else :status="promosi.status" /></dd></div>
                <div><dt class="text-xs text-muted-foreground">Diajukan</dt><dd class="mt-1">{{ waktu(promosi.created_at) }}</dd></div>
                <div><dt class="text-xs text-muted-foreground">Berakhir</dt><dd class="mt-1">{{ promosi.status === 'approved' ? waktu(promosi.expires_at) : '-' }}</dd></div>
                <div v-if="promosi.note" class="sm:col-span-3"><dt class="text-xs text-muted-foreground">Catatan admin</dt><dd class="mt-1">{{ promosi.note }}</dd></div>
            </dl>
        </section>
        <Grafik v-if="!bisaPutuskan" judul="Tayangan dan klik" :data="harian" :nama="['Tayangan', 'Klik']" />
        <section v-if="bisaPutuskan" class="space-y-4 rounded-xl border bg-card p-5">
            <ProofPreview v-if="promosi.has_proof" :src="`/api/admin/promotions/${promosi.id}/proof`" :title="`${pengaju?.kos_name} · ${rupiah(promosi.amount)}`" />
            <label class="grid gap-1 text-sm font-medium">Catatan untuk pemilik
                <textarea v-model="catatan" maxlength="500" rows="2" class="w-full rounded-md border bg-background p-3 font-normal" placeholder="Opsional — alasan penolakan atau catatan verifikasi" />
            </label>
            <div class="flex justify-end gap-2 text-sm">
                <button type="button" :disabled="sibuk" class="min-h-10 rounded-full border px-5 disabled:opacity-50" @click="putuskan(false)">Tolak</button>
                <button type="button" :disabled="sibuk" class="min-h-10 rounded-full bg-primary px-5 text-primary-foreground disabled:opacity-50" @click="putuskan(true)">Setujui</button>
            </div>
        </section>
    </main>
</template>
