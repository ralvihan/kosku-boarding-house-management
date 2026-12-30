<script setup lang="ts">
import { History, Megaphone, Package } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import BannerKosong from '@/components/kosku/BannerKosong.vue';
import Potong from '@/components/kosku/Potong.vue';
import Tabs from '@/components/kosku/Tabs.vue';
import { nada } from '@/lib/status';
import DataTable from '@/components/kosku/DataTable.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import Flash from '@/components/kosku/Flash.vue';
import ConfirmDialog from '@/components/kosku/ConfirmDialog.vue';
import { sessionApi as api } from '@/services/sessionApi';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { tanggal } from '@/lib/waktu';
import { rupiah } from '@/services/format';
import AdminNav from '@/components/AdminNav.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Pencil, Power, Trash2 } from '@lucide/vue';
import Pagination from '@/components/kosku/Pagination.vue';
import PaymentMethodsAdmin, { type Method } from '@/components/kosku/PaymentMethodsAdmin.vue';
import { computed, ref, watch } from 'vue';
import PromotionAnalytics from '@/components/PromotionAnalytics.vue';

type Promotion = {
    id: number;
    kos_id: number;
    kos_name: string;
    owner_name: string;
    owner_avatar_url: string | null;
    owner_email: string;
    method: string | null;
    amount: number;
    duration_days: number;
    status: 'pending' | 'approved' | 'rejected';
    is_paused: boolean;
    note: string | null;
    has_proof: boolean;
    created_at: string;
    decided_at: string | null;
    expires_at: string | null;
    views: number;
    clicks: number;
    today_views: number;
    today_clicks: number;
};

const props = defineProps<{
    promotions: Promotion[];
    metrics: {
        kos_count: number;
        total: number;
        pending: number;
        approved: number;
        rejected: number;
        active: number;
        views: number;
        clicks: number;
        daily: {
            date: string;
            submissions: number;
            views: number;
            clicks: number;
        }[];
        monthly: {
            date: string;
            submissions: number;
            views: number;
            clicks: number;
        }[];
    };
    methods: Method[];
    packages: {
        id: number;
        title: string;
        banner_url: string | null;
        price: number;
        duration_days: number;
        is_active: boolean;
    }[];
}>();

const error = ref('');
const hapusId = ref<number | null>(null);

function hapus() {
    const id = hapusId.value;
    ubahPaket(() => api.delete(`/admin/promo-packages/${id}`));
}

async function ubahPaket(aksi: () => Promise<unknown>) {
    error.value = '';
    hapusId.value = null;
    try {
        await aksi();
        router.reload({ only: ['packages'] });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Paket tidak dapat diubah.';
    }
}

const historyPage = ref(1);

const pending = computed(() => props.promotions.filter((promotion) => promotion.status === 'pending'));
const history = computed(() => props.promotions);

const historyPageCount = computed(() =>
    Math.max(1, Math.ceil(history.value.length / 10)),
);
const visibleHistory = computed(() =>
    history.value.slice((historyPage.value - 1) * 10, historyPage.value * 10),
);

watch(historyPageCount, (count) => {
    if (historyPage.value > count) historyPage.value = count;
});

function dateLabel(value: string | null) {
    return value
        ? tanggal(value)
        : '—';
}

const tab = ref('review');
</script>

<template>
    <Head title="Promosi platform" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <AdminNav />
            </div>
        </header>

        <Tabs v-model="tab" :tabs="[{ id: 'review', label: 'Menunggu ditinjau', count: pending.length }, { id: 'packages', label: 'Paket iklan' }, { id: 'history', label: 'Riwayat' }, { id: 'analytics', label: 'Analitik' }, { id: 'payment-methods', label: 'Metode pembayaran' }]" />
        <PromotionAnalytics v-show="tab === 'analytics'"
            :metrics="metrics"
            scope="Keseluruhan KosKu"
            show-kos-count
        />

        <PaymentMethodsAdmin v-show="tab === 'payment-methods'" :methods="methods" />

        <section v-show="tab === 'review'" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Menunggu ditinjau</h2>
            <DataTable :items="pending" :search-keys="['kos_name', 'owner_name', 'owner_email']" search-placeholder="Cari nama kos, pemilik, atau email..." v-slot="{ items: baris }">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[850px] text-left text-sm">
                        <thead class="border-b text-muted-foreground">
                            <tr>
                                <th class="p-2">Kos</th>
                                <th class="p-2">Pengaju</th>
                                <th class="p-2">Email</th>
                                <th class="mid p-2">Diajukan</th>
                                <th class="num p-2">Biaya</th>
                                <th class="mid p-2">Durasi</th>
                                <th class="mid p-2">Status</th>
                                <th class="mid p-2">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="promotion in baris" :key="promotion.id" class="border-b last:border-0">
                                <td class="p-2"><strong><Potong :teks="promotion.kos_name" :maks="24" /></strong></td>
                                <td class="p-2"><UserIdentity :name="promotion.owner_name" :avatar-url="promotion.owner_avatar_url ?? ''" /></td>
                                <td class="p-2"><Potong :teks="promotion.owner_email" :maks="24" /></td>
                                <td class="mid p-2">{{ dateLabel(promotion.created_at) }}</td>
                                <td class="num p-2">{{ rupiah(promotion.amount) }}</td>
                                <td class="mid p-2">{{ promotion.duration_days }} hari</td>
                                <td class="mid p-2"><StatusBadge :status="promotion.status" /></td>
                                <td class="mid p-2">
                                    <Link :href="`/admin/promotions/detail/${promotion.id}`" class="icon-action" title="Lihat detail" :aria-label="`Detail promosi ${promotion.kos_name}`">
                                        <Eye class="size-4" />
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="!baris.length">
                                <td colspan="8" class="p-4 text-center text-muted-foreground"><DataKosong :ikon="Megaphone">Tidak ada promosi yang menunggu verifikasi.</DataKosong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </DataTable>
        </section>

        <section v-show="tab === 'packages'" class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Paket iklan</h2>
                <Link href="/admin/promo-packages/create" class="rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">Tambah paket</Link>
            </div>
            <Flash v-model="error" tone="bad" />
            <div class="overflow-x-auto">
                <table class="w-full min-w-[700px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Banner</th>
                            <th class="p-2">Judul</th>
                            <th class="num p-2">Harga</th>
                            <th class="mid p-2">Durasi</th>
                            <th class="mid p-2">Status</th>
                            <th class="mid p-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in packages" :key="p.id" class="border-b last:border-0">
                            <td class="p-2"><img v-if="p.banner_url" :src="p.banner_url" alt="" class="h-10 w-30 rounded object-cover" /><BannerKosong v-else class="h-10 w-30 rounded" /></td>
                            <td class="p-2"><Potong :teks="p.title" :maks="30" /></td>
                            <td class="num p-2">{{ rupiah(p.price) }}</td>
                            <td class="mid p-2">{{ p.duration_days }} hari</td>
                            <td class="mid p-2"><span class="badge" :class="p.is_active ? 'good' : 'bad'">{{ p.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="mid p-2">
                                <div class="flex justify-center gap-1">
                                    <Link :href="`/admin/promo-packages/${p.id}/edit`" class="icon-action" title="Ubah" aria-label="Ubah paket"><Pencil class="size-4" /></Link>
                                    <button type="button" class="icon-action" :title="p.is_active ? 'Nonaktifkan' : 'Aktifkan'" :aria-label="p.is_active ? 'Nonaktifkan paket' : 'Aktifkan paket'" @click="ubahPaket(() => api.post(`/admin/promo-packages/${p.id}/toggle`))"><Power class="size-4" /></button>
                                    <button type="button" class="icon-action" title="Hapus" aria-label="Hapus paket" @click="hapusId = p.id"><Trash2 class="size-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!packages.length">
                            <td colspan="6" class="p-4 text-center text-muted-foreground"><DataKosong :ikon="Package">Belum ada paket iklan.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ConfirmDialog v-if="hapusId !== null" pesan="Hapus paket iklan ini?" tombol="Hapus" @jawab="(ya) => (ya ? hapus() : (hapusId = null))" />
        </section>

        <section v-show="tab === 'history'" class="space-y-3 rounded-xl border bg-card p-5">
            <div>
                <h2 class="text-lg font-semibold">Riwayat promosi</h2>
                <p class="text-sm text-muted-foreground">
                    Semua pengajuan, termasuk yang menunggu, diterima, dan
                    ditolak.
                </p>
            </div>
            <DataTable :items="history" :search-keys="['kos_name', 'owner_name', 'owner_email']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Diterima' }, { value: 'rejected', label: 'Ditolak' }]" search-placeholder="Cari nama kos, pengaju, atau email..." v-slot="{ items: baris }">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Kos</th>
<th class="p-2">Pengaju</th>
<th class="p-2">Email</th>
                            <th class="mid p-2">Diajukan</th>
                            <th class="num p-2">Biaya</th>
                            <th class="mid p-2">Durasi</th>
                            <th class="mid p-2">Status</th>
                            <th class="num p-2">Tayangan</th>
                            <th class="num p-2">Klik</th>
                            <th class="mid p-2">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="promotion in baris"
                            :key="promotion.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-2">
                                <strong><Potong :teks="promotion.kos_name" :maks="24" /></strong>
                                </td>
<td class="p-2"><UserIdentity :name="promotion.owner_name" :avatar-url="promotion.owner_avatar_url ?? ''" /></td>
<td class="p-2"><Potong :teks="promotion.owner_email" :maks="24" />
                            </td>
                            <td class="mid p-2">
                                {{ dateLabel(promotion.created_at) }}
                            </td>
                            <td class="num p-2">{{ rupiah(promotion.amount) }}</td>
                            <td class="mid p-2">
                                {{ promotion.duration_days }} hari
                            </td>
                            <td class="mid p-2">
                                <span v-if="promotion.is_paused" class="badge bad">Dinonaktifkan</span>
                                <span v-else class="badge" :class="nada(promotion.status)">{{ promotion.status === 'approved' ? 'Diterima' : promotion.status === 'rejected' ? 'Ditolak' : 'Menunggu' }}</span>
                            </td>
                            <td class="num p-2">
                                {{
                                    promotion.status === 'approved'
                                        ? promotion.views
                                        : 0
                                }}
                            </td>
                            <td class="num p-2">
                                {{
                                    promotion.status === 'approved'
                                        ? promotion.clicks
                                        : 0
                                }}
                            </td>
                            <td class="mid p-2">
                                <Link
                                    :href="`/admin/promotions/detail/${promotion.id}`"
                                    class="icon-action"
                                    title="Lihat detail"
                                    :aria-label="`Detail promosi ${promotion.kos_name}`"
                                >
                                    <Eye class="size-4" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!history.length">
                            <td
                                colspan="10"
                                class="p-4 text-center text-muted-foreground"
                            ><DataKosong :ikon="History">Belum ada riwayat promosi.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            </DataTable>
        </section>

    </main>
</template>
