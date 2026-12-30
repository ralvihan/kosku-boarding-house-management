<script setup lang="ts">
import { History, Package } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import BannerKosong from '@/components/kosku/BannerKosong.vue';
import { Eye } from '@lucide/vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Flash from '@/components/kosku/Flash.vue';
import PaymentPicker from '@/components/kosku/PaymentPicker.vue';
import type { Method } from '@/components/kosku/PaymentMethodsAdmin.vue';
import { tanggal } from '@/lib/waktu';
import { useSection } from '@/composables/useSection';
import { rupiah } from '@/services/format';
import { Link, Head } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PromotionAnalytics from '@/components/PromotionAnalytics.vue';
import { Button } from '@/components/ui/button';
import { sessionApi as api } from '@/services/sessionApi';

type Promotion = {
    id: number;
    kos_id: number;
    amount: number;
    duration_days: number;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    has_proof: boolean;
    created_at: string;
    decided_at: string | null;
    expires_at: string | null;
    is_active: boolean;
    is_paused: boolean;
    package_title: string | null;
    starts_at: string | null;
    views: number;
    clicks: number;
    today_views: number;
    today_clicks: number;
};

type Overview = {
    packages: {
        id: number;
        title: string;
        description: string;
        banner_url: string | null;
        price: number;
        duration_days: number;
        bought: boolean;
    }[];
    methods: Method[];
    promotion: Promotion | null;
    history: Promotion[];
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
};

const props = defineProps<{ kosId: number; overview: Overview }>();
const overview = ref(props.overview);
const proof = ref<File | null>(null);
const proofInputKey = ref(0);
const method = ref('');
const packageId = ref<number | null>(null);
const paket = computed(() => overview.value.packages.find((p) => p.id === packageId.value && !p.bought));
const error = ref('');
const message = ref('');
const submitting = ref(false);

watch(
    () => props.overview,
    (value) => {
        overview.value = value;
    },
);


function statusLabel(status: Promotion['status']) {
    return status === 'approved'
        ? 'Diterima'
        : status === 'rejected'
          ? 'Ditolak'
          : 'Menunggu';
}

// Status tayang: yang disetujui dibedakan antara aktif, dinonaktifkan, dan sudah berakhir.
function statusTayang(item: Promotion): [string, string] {
    if (item.status === 'pending') return ['Menunggu', 'warn'];
    if (item.status === 'rejected') return ['Ditolak', 'bad'];
    if (item.is_paused) return ['Dinonaktifkan', 'bad'];
    return item.is_active ? ['Aktif', 'good'] : ['Berakhir', ''];
}

function chooseProof(event: Event) {
    proof.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

async function submit() {
    error.value = '';
    message.value = '';
    if (!proof.value) {
        error.value = 'Pilih bukti transfer terlebih dahulu.';
        return;
    }

    if (!overview.value.methods.some((m) => m.code === method.value)) {
        error.value = 'Pilih metode pembayaran terlebih dahulu.';
        return;
    }

    if (!paket.value) {
        error.value = 'Pilih paket promosi terlebih dahulu.';
        return;
    }

    const form = new FormData();
    form.append('package_id', String(paket.value.id));
    form.append('proof', proof.value);
    form.append('method', method.value);
    submitting.value = true;
    try {
        await api.upload(`/kos/${props.kosId}/promotion`, form);
        overview.value = await api.get(`/kos/${props.kosId}/promotion`);
        proof.value = null;
        proofInputKey.value++;
        message.value =
            'Bukti pembayaran terkirim. Tunggu verifikasi admin platform.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan promosi gagal dikirim.';
    } finally {
        submitting.value = false;
    }
}

const section = useSection();

// Promosi yang sedang berjalan atau menunggu; kalau tidak ada, dianggap tidak aktif.
const ringkasTayang = computed<[string, string][]>(() => {
    const p = overview.value.history.find((h) => h.is_active || h.is_paused || h.status === 'pending');

    return [
        ['Status promosi', p ? statusTayang(p)[0] : 'Tidak aktif'],
        ['Masa tayang', p?.starts_at && p.expires_at ? `${tanggal(p.starts_at)} – ${tanggal(p.expires_at)}` : '-'],
    ];
});
</script>

<template>
    <Head title="Promosi kos" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <nav class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-full border bg-card p-1" aria-label="Promosi">
            <Link :href="`/properties/${kosId}/promotion`" class="rounded-full px-4 py-2 text-sm font-medium whitespace-nowrap" :class="section !== 'saya' ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'" preserve-scroll>Ajukan promosi</Link>
            <Link :href="`/properties/${kosId}/promotion/history`" class="rounded-full px-4 py-2 text-sm font-medium whitespace-nowrap" :class="section === 'saya' ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'" preserve-scroll>Promosi saya</Link>
        </nav>

        <section v-show="section !== 'saya'" class="space-y-4 rounded-xl border bg-card p-5">
            <div>
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    Pilihan KosKu
                </p>
                <h2 class="mt-1 text-lg font-semibold">Ajukan promosi</h2>
                <p class="text-sm text-muted-foreground">
                    Pilih paket iklan. Tiap paket bisa dibeli satu kali per kos.
                </p>
            </div>

            <p v-if="overview.promotion?.is_paused" class="text-sm text-muted-foreground">
                Promosi sedang dinonaktifkan admin. Sisa masa tayang tidak berkurang.
            </p>
            <p v-else-if="overview.promotion?.is_active" class="text-sm text-muted-foreground">
                Promosi aktif sampai {{ tanggal(overview.promotion.expires_at) }}.
            </p>
            <p v-else-if="overview.promotion?.status === 'pending'" class="text-sm text-muted-foreground">
                Menunggu verifikasi sejak {{ tanggal(overview.promotion.created_at) }}.
            </p>

            <template v-else>
                <p
                    v-if="overview.promotion?.status === 'rejected'"
                    class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm"
                >
                    Pengajuan ditolak{{
                        overview.promotion.note
                            ? `: ${overview.promotion.note}`
                            : '.'
                    }}
                </p>
                <div v-if="!overview.packages.length" class="text-sm text-muted-foreground"><DataKosong :ikon="Package">Belum ada paket promosi.</DataKosong></div>
                <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <button v-for="p in overview.packages" :key="p.id" type="button" :disabled="p.bought" class="flex h-full flex-col overflow-hidden rounded-xl border text-left disabled:opacity-50" :class="{ 'border-primary ring-2 ring-primary': packageId === p.id }" @click="packageId = p.id">
                        <img v-if="p.banner_url" :src="p.banner_url" alt="" class="aspect-[3/1] w-full object-cover" />
                        <BannerKosong v-else class="aspect-[3/1] w-full" />
                        <span class="flex w-full flex-1 flex-col gap-1 p-3">
                            <strong class="line-clamp-1">{{ p.title }}</strong>
                            <span class="line-clamp-2 min-h-10 text-sm break-words text-muted-foreground" :title="p.description">{{ p.description }}</span>
                            <span class="mt-auto pt-1 text-sm font-semibold">{{ rupiah(p.price) }} · {{ p.duration_days }} hari</span>
                            <span v-if="p.bought" class="badge w-fit">Sudah dibeli</span>
                        </span>
                    </button>
                </div>
                <div
                    v-if="paket && overview.methods.length"
                    class="space-y-4 rounded-lg border p-4"
                >
                    <PaymentPicker v-model="method" :methods="overview.methods" :amount="paket.price" />
                    <form class="space-y-3" @submit.prevent="submit">
                        <label class="grid gap-2 text-sm font-medium">
                            3. Unggah bukti transfer
                            <input
                                :key="proofInputKey"
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                required
                                @change="chooseProof"
                            />
                            <span class="font-normal text-muted-foreground">
                                JPG, PNG, WEBP, atau PDF; maksimal 5 MB.
                            </span>
                        </label>
                        <div class="flex justify-end">
                        <Button type="submit" :disabled="submitting || !method">
                            {{ submitting ? 'Mengirim...' : 'Ajukan promosi' }}
                        </Button>
                        </div>
                    </form>
                </div>
                <p v-else-if="!overview.methods.length" class="text-sm text-muted-foreground">
                    Semua metode pembayaran sedang tidak tersedia. Coba lagi nanti.
                </p>
            </template>
        </section>

        <div v-show="section === 'saya'" class="space-y-5">
            <PromotionAnalytics
                :metrics="overview.metrics"
                :tayang="ringkasTayang"
                :scope="`Statistik · Kos #${kosId}`"
            />

            <section class="space-y-3 rounded-xl border bg-card p-5">
                <div>
                    <p
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Riwayat pengajuan
                    </p>
                    <h2 class="mt-1 text-lg font-semibold">Promosi saya</h2>
                </div>
                <DataTable :items="overview.history" :search-keys="['created_at', 'amount']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Disetujui' }, { value: 'rejected', label: 'Ditolak' }]" search-placeholder="Cari tanggal atau nominal..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                    <table class="w-full min-w-[850px] text-left text-sm">
                        <thead class="border-b text-muted-foreground">
                            <tr>
                                <th class="p-2">Paket</th>
                                <th class="mid p-2">Diajukan</th>
                                <th class="num p-2">Nominal</th>
                                <th class="mid p-2">Durasi</th>
                                <th class="mid p-2">Status</th>
                                <th class="mid p-2">Masa tayang</th>
                                <th class="mid p-2">Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in baris"
                                :key="item.id"
                                class="border-b last:border-0"
                            >
                                <td class="p-2">{{ item.package_title ?? '-' }}</td>
                                <td class="mid p-2">
                                    {{ tanggal(item.created_at) }}
                                </td>
                                <td class="num p-2">{{ rupiah(item.amount) }}</td>
                                <td class="mid p-2">{{ item.duration_days }} hari</td>
                                <td class="mid p-2"><span class="badge whitespace-nowrap" :class="statusTayang(item)[1]">{{ statusTayang(item)[0] }}</span></td>
                                <td class="mid p-2 whitespace-nowrap">{{ item.starts_at && item.expires_at ? `${tanggal(item.starts_at)} – ${tanggal(item.expires_at)}` : '-' }}</td>
                                <td class="mid p-2">
                                    <Link :href="`/properties/${kosId}/promotion/detail/${item.id}`" class="icon-action" title="Lihat statistik" aria-label="Lihat statistik"><Eye class="size-4" /></Link>
                                </td>
                            </tr>
                            <tr v-if="!baris.length">
                                <td
                                    colspan="7"
                                    class="p-4 text-center text-muted-foreground"
                                ><DataKosong :ikon="History">Belum ada riwayat pengajuan promosi.</DataKosong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
</DataTable>
            </section>
        </div>
    </main>
</template>
