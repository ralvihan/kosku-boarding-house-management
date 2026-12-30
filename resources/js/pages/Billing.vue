<script setup lang="ts">
import { HandCoins, ReceiptText, Wallet } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import Grafik from '@/components/Grafik.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import LihatDetail from '@/components/kosku/LihatDetail.vue';
import { Eye } from '@lucide/vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import { ChevronLeft } from '@lucide/vue';
import InputTanggal from '@/components/kosku/InputTanggal.vue';
import { periode, tanggal, jam } from '@/lib/waktu';
import { useSection } from '@/composables/useSection';
import { rupiah } from '@/services/format';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { notify } from '@/lib/toast';
import { computed, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Invoice = {
    id: number;
    period: string;
    amount: number;
    reduced: number;
    paid: number;
    remaining: number;
    due_date: string;
    effective_due: string;
    status: string;
    overdue: boolean;
    has_pending_payment: boolean;
    resident_name: string;
    room_number: string;
};

type Payment = {
    id: number;
    invoice_id: number;
    period: string;
    amount: number;
    method: string;
    has_proof: boolean;
    status: string;
    note: string | null;
    resident_name: string;
    room_number: string;
    created_at: string;
};

type Adjustment = {
    id: number;
    invoice_id: number;
    period: string;
    type: string;
    amount: number;
    promised_date: string | null;
    reason: string;
    status: string;
    resident_name: string;
    room_number: string;
    requested_by: string;
    created_at: string;
};

const props = defineProps<{
    kosId: number;
    invoices: Invoice[];
    payments: Payment[];
    adjustments: Adjustment[];
    role: string;
}>();
const invoices = ref([...props.invoices]);
const payments = ref([...props.payments]);
const adjustments = ref([...props.adjustments]);
const showingEnded = ref(false);
const period = ref(new Date().toLocaleDateString('sv-SE').slice(0, 7));
const selectedInvoice = ref<Invoice | null>(null);
const actionMode = ref<'cash' | 'adjust'>('cash');
const cashAmount = ref(0);
const cashNote = ref('');
const cashProof = ref<File | null>(null);
const adjustmentType = ref('');
const adjustmentAmount = ref(0);
const promisedDate = ref('');
const adjustmentReason = ref('');
const error = ref('');
const message = ref('');
const busy = ref(false);

const invoiceStatus = (invoice: Invoice) => {
    if (
        invoice.has_pending_payment ||
        invoice.status === 'pending_verification'
    )
        return 'Menunggu verifikasi';
    if (invoice.overdue) return 'Terlambat';
    const labels: Record<string, string> = {
        unpaid: 'Belum dibayar',
        partial: 'Dibayar sebagian',
        paid: 'Lunas',
        waived: 'Dipotong penuh',
        cancelled: 'Dibatalkan',
    };
    return labels[invoice.status] ?? invoice.status;
};

async function load() {
    error.value = '';
    try {
        const tenancyStatus = showingEnded.value ? 'ended' : 'active';
        const [invoiceResult, paymentResult, adjustmentResult] =
            await Promise.all([
                api.get(
                    `/kos/${props.kosId}/invoices?tenancy_status=${tenancyStatus}`,
                ),
                api.get(`/kos/${props.kosId}/payments`),
                api.get(`/kos/${props.kosId}/adjustments`),
            ]);
        invoices.value = invoiceResult;
        payments.value = paymentResult;
        adjustments.value = adjustmentResult;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Data tagihan gagal dimuat.';
    }
}

async function generateInvoices() {
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        const result = await api.post(`/kos/${props.kosId}/invoices/generate`, {
            period: period.value,
        });
        message.value = result.created ? `${result.created} tagihan baru dibuat.` : 'Tidak ada tagihan baru untuk periode ini.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Tagihan gagal dibuat.';
    } finally {
        busy.value = false;
    }
}

function openCash(invoice: Invoice) {
    selectedInvoice.value = invoice;
    actionMode.value = 'cash';
    cashAmount.value = invoice.remaining;
    cashNote.value = '';
    error.value = '';
    message.value = '';
}

function openAdjustment(invoice: Invoice) {
    selectedInvoice.value = invoice;
    actionMode.value = 'adjust';
    adjustmentType.value = '';
    adjustmentAmount.value = invoice.remaining;
    promisedDate.value = '';
    adjustmentReason.value = '';
    error.value = '';
    message.value = '';
}

async function recordCash() {
    if (!selectedInvoice.value) return;
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        const form = new FormData();
        form.append('amount', String(cashAmount.value));
        form.append('note', cashNote.value);
        if (cashProof.value) form.append('proof', cashProof.value);
        await api.upload(`/kos/${props.kosId}/invoices/${selectedInvoice.value.id}/cash`, form);
        notify('Pembayaran tunai dicatat.');
        router.visit(daftar);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pembayaran tunai gagal dicatat.';
    } finally {
        busy.value = false;
    }
}

async function submitAdjustment() {
    if (!selectedInvoice.value) return;
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        const body: Record<string, string | number> = {
            type: adjustmentType.value,
            reason: adjustmentReason.value,
        };
        if (adjustmentType.value === 'extend') {
            body.promised_date = promisedDate.value;
        } else if (adjustmentType.value === 'reduce') {
            body.amount = adjustmentAmount.value;
        }
        const result = await api.post(
            `/kos/${props.kosId}/invoices/${selectedInvoice.value.id}/adjust`,
            body,
        );
        notify(
            result.status === 'approved'
                ? 'Keringanan langsung diterapkan.'
                : 'Pengajuan keringanan menunggu persetujuan pemilik.',
        );
        router.visit(daftar);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Keringanan gagal diterapkan.';
    } finally {
        busy.value = false;
    }
}

async function decidePayment(payment: Payment, confirm: boolean) {
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        await api.post(
            `/kos/${props.kosId}/payments/${payment.id}/${confirm ? 'confirm' : 'reject'}`,
            {},
        );
        message.value = confirm
            ? 'Pembayaran dikonfirmasi.'
            : 'Pembayaran ditolak.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Status pembayaran gagal diperbarui.';
    } finally {
        busy.value = false;
    }
}

async function decideAdjustment(adjustment: Adjustment, approve: boolean) {
    error.value = '';
    message.value = '';
    busy.value = true;
    try {
        await api.post(
            `/kos/${props.kosId}/adjustments/${adjustment.id}/decide`,
            { approve },
        );
        message.value = approve
            ? 'Pengajuan disetujui dan diterapkan.'
            : 'Pengajuan ditolak.';
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan gagal diputuskan.';
    } finally {
        busy.value = false;
    }
}

function toggleEnded() {
    showingEnded.value = !showingEnded.value;
    selectedInvoice.value = null;
    void load();
}

const section = useSection();

// /billing/{invoiceId}/tunai atau /keringanan = halaman formnya.
const daftar = `/properties/${usePage().props.currentKos?.slug ?? props.kosId}/billing`;
const halaman = usePage().url.split('?')[0].match(/\/billing\/(\d+)\/(cash|adjustment)$/);
const detailBayar = usePage().url.split('?')[0].match(/\/billing\/(\d+)\/payments$/);
const bayar = computed(() => payments.value.find((p) => p.id === Number(detailBayar?.[1])));
const sama = (x: { resident_name: string; room_number: string }, y?: { resident_name: string; room_number: string } | null) => x.resident_name === y?.resident_name && x.room_number === y?.room_number;
const grafikBayar = computed(() => {
    const total = new Map<string, number>();
    for (const p of payments.value) if (p.status === 'confirmed' && sama(p, bayar.value)) total.set(p.period, (total.get(p.period) ?? 0) + p.amount);
    return [...total].sort().map(([p, a]) => ({ label: periode(p), a }));
});
const grafikTagihan = computed(() => props.invoices.filter((i) => sama(i, selectedInvoice.value)).sort((x, y) => x.period.localeCompare(y.period)).map((i) => ({ label: periode(i.period), a: i.amount, b: i.paid })));
if (halaman) {
    const buka = halaman[2] === 'cash' ? openCash : openAdjustment;
    const cari = (list: Invoice[]) => list.find((i) => i.id === Number(halaman[1]));
    const aktif = cari(props.invoices);
    if (aktif) buka(aktif);
    // Tagihan arsip (penghuni yang sudah keluar) tidak ikut di props.
    else void api.get(`/kos/${props.kosId}/invoices?tenancy_status=ended`).then((list) => { const lama = cari(list); if (lama) buka(lama); });
}
</script>

<template>
    <Head title="Tagihan & pembayaran" />

    <main v-if="!halaman && !detailBayar" class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <section v-show="!section"
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-5"
        >
            <label class="grid gap-1 text-sm">
                Periode tagihan
                <InputTanggal v-model="period" type="month" />
            </label>
            <button
                type="button"
                :disabled="busy || showingEnded"
                class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                @click="generateInvoices"
            >
                Buat tagihan bulanan
            </button>
            <button
                type="button"
                class="back-link min-h-10 rounded-full border px-5 text-sm"
                @click="toggleEnded"
            >
                <ChevronLeft v-if="showingEnded" class="size-4" aria-hidden="true" />
                {{
                    showingEnded
                        ? 'Kembali ke tagihan aktif'
                        : 'Lihat arsip sewa berakhir'
                }}
            </button>
            <p class="w-full text-sm text-muted-foreground">
                Pembuatan tagihan idempoten: menjalankan periode yang sama tidak
                menggandakan tagihan.
            </p>
        </section>

        <section v-show="!section" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">
                {{ showingEnded ? 'Arsip tagihan' : 'Tagihan penghuni aktif' }}
            </h2>
            <p class="text-sm text-muted-foreground">
                Pembayaran transfer baru mengubah tagihan setelah dikonfirmasi.
                Pembayaran sebagian akan tetap menunjukkan sisa tagihan.
            </p>
            <DataTable :items="invoices" :search-keys="['room_number', 'resident_name', 'period']" filter-key="status" :filters="[{ value: 'unpaid', label: 'Belum dibayar' }, { value: 'pending_verification', label: 'Menunggu verifikasi' }, { value: 'partial', label: 'Dibayar sebagian' }, { value: 'paid', label: 'Lunas' }, { value: 'waived', label: 'Dibebaskan' }, { value: 'cancelled', label: 'Dibatalkan' }]" search-placeholder="Cari kamar atau penghuni..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="mid p-3">Periode</th>
                            <th class="p-3">Kamar</th>
<th class="p-3">Penghuni</th>
                            <th class="num p-3">Tagihan</th>
                            <th class="num p-3">Dibayar</th>
                            <th class="num p-3">Sisa</th>
                            <th class="mid p-3">Jatuh tempo</th>
                            <th class="mid p-3">Status</th>
                            <th class="p-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in baris"
                            :key="invoice.id"
                            class="border-b last:border-0"
                        >
                            <td class="mid p-3">{{ periode(invoice.period) }}</td>
                            <td class="p-3">
                                <strong><Potong :teks="invoice.room_number" :maks="10" /></strong>
</td>
<td class="p-3">
<Potong :teks="invoice.resident_name" :maks="20" />
                            </td>
                            <td class="num p-3">
                                {{ rupiah(invoice.amount) }}
                                <div
                                    v-if="invoice.reduced"
                                    class="text-xs text-muted-foreground"
                                >
                                    Keringanan {{ rupiah(invoice.reduced) }}
                                </div>
                            </td>
                            <td class="num p-3">{{ rupiah(invoice.paid) }}</td>
                            <td class="num p-3">{{ rupiah(invoice.remaining) }}</td>
                            <td class="mid p-3">{{ tanggal(invoice.effective_due) }}</td>
                            <td class="mid p-3"><span class="badge" :class="invoice.overdue ? 'bad' : ['paid', 'waived'].includes(invoice.status) ? 'good' : 'warn'">{{ invoiceStatus(invoice) }}</span></td>
                            <td class="p-3">
                                <Link v-if="
                                        !showingEnded &&
                                        invoice.remaining > 0 &&
                                        [
                                            'unpaid',
                                            'pending_verification',
                                            'partial',
                                        ].includes(invoice.status)
                                    " :href="`${daftar}/${invoice.id}/cash`" class="rounded-full border px-3 py-1.5 text-xs disabled:opacity-50">Catat tunai</Link>
                                <Link v-if="
                                        !showingEnded &&
                                        invoice.remaining > 0 &&
                                        [
                                            'unpaid',
                                            'pending_verification',
                                            'partial',
                                        ].includes(invoice.status)
                                    " :href="`${daftar}/${invoice.id}/adjustment`" class="ml-1 rounded-full border px-3 py-1.5 text-xs disabled:opacity-50">Keringanan</Link>
                            </td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td
                                colspan="9"
                                class="p-6 text-center text-muted-foreground"
                            ><DataKosong :ikon="ReceiptText">Belum ada tagihan untuk periode ini.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>


        </section>

        <section v-show="section === 'keringanan'" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Pengajuan keringanan</h2>
            <DataTable :items="adjustments" :search-keys="['room_number', 'resident_name', 'reason']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'approved', label: 'Disetujui' }, { value: 'rejected', label: 'Ditolak' }]" search-placeholder="Cari kamar, penghuni, atau alasan..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full min-w-[700px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="mid p-3">Periode</th>
<th class="p-3">Kamar</th>
<th class="p-3">Penghuni</th>
                            <th class="mid p-3">Jenis</th>
                            <th class="p-3">Permintaan</th>
                            <th class="p-3">Alasan</th>
                            <th class="mid p-3">Status</th>
                            <th class="p-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="adjustment in baris"
                            :key="adjustment.id"
                            class="border-b last:border-0"
                        >
                            <td class="mid p-3">{{ periode(adjustment.period) }}</td>
<td class="p-3"><strong><Potong :teks="adjustment.room_number" :maks="10" /></strong></td>
<td class="p-3">
<Potong :teks="adjustment.resident_name" :maks="20" />
                            </td>
                            <td class="mid p-3">
                                {{
                                    adjustment.type === 'extend'
                                        ? 'Tunda'
                                        : adjustment.type === 'reduce'
                                          ? 'Kurangi'
                                          : 'Putihkan'
                                }}
                            </td>
                            <td class="p-3">
                                {{
                                    adjustment.type === 'extend'
                                        ? tanggal(adjustment.promised_date)
                                        : rupiah(adjustment.amount)
                                }}
                            </td>
                            <td class="p-3">
                                <Potong :teks="adjustment.reason" :maks="30" />
                                <div class="text-xs text-muted-foreground">
                                    Diajukan <Potong :teks="adjustment.requested_by" :maks="20" />
                                </div>
                            </td>
                            <td class="mid p-3">
                                <StatusBadge :status="adjustment.status" />
                            </td>
                            <td class="p-3">
                                <div
                                    v-if="
                                        role === 'owner' &&
                                        adjustment.status === 'pending'
                                    "
                                    class="flex gap-2"
                                >
                                    <button
                                        type="button"
                                        :disabled="busy"
                                        class="rounded-full bg-primary px-3 py-1.5 text-xs text-primary-foreground disabled:opacity-50"
                                        @click="
                                            decideAdjustment(adjustment, true)
                                        "
                                    >
                                        Setujui
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="busy"
                                        class="rounded-full border px-3 py-1.5 text-xs disabled:opacity-50"
                                        @click="
                                            decideAdjustment(adjustment, false)
                                        "
                                    >
                                        Tolak
                                    </button>
                                </div>
                            <LihatDetail judul="Keringanan tagihan" :baris="[['Penghuni', adjustment.resident_name], ['Kamar', adjustment.room_number], ['Periode', periode(adjustment.period)], ['Alasan', adjustment.reason], ['Diajukan oleh', adjustment.requested_by], ['Status', adjustment.status === 'pending' ? 'Menunggu' : adjustment.status === 'approved' ? 'Disetujui' : 'Ditolak']]" />
</td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td
                                colspan="8"
                                class="p-6 text-center text-muted-foreground"
                            ><DataKosong :ikon="HandCoins">Belum ada pengajuan keringanan.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
        </section>

        <section v-show="section === 'pembayaran'" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Pembayaran masuk</h2>
            <DataTable :items="payments" :search-keys="['room_number', 'resident_name', 'note']" filter-key="status" :filters="[{ value: 'pending', label: 'Menunggu' }, { value: 'confirmed', label: 'Terkonfirmasi' }, { value: 'rejected', label: 'Ditolak' }]" search-placeholder="Cari kamar atau penghuni..." v-slot="{ items: baris, search, filter }">
<div class="overflow-x-auto">
                <table class="w-full min-w-[750px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="mid p-3">Tanggal</th>
                            <th class="p-3">Kamar</th>
<th class="p-3">Penghuni</th>
                            <th class="mid p-3">Tagihan</th>
                            <th class="num p-3">Nominal</th>
                            <th class="mid p-3">Metode</th>
                            <th class="p-3">Status</th>
<th class="p-3">Catatan</th>
                            <th class="p-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="payment in baris"
                            :key="payment.id"
                            class="border-b last:border-0"
                        >
                            <td class="mid p-3">
                                {{ tanggal(payment.created_at) }}, {{ jam(payment.created_at) }}
                            </td>
                            <td class="p-3">
                                <strong><Potong :teks="payment.room_number" :maks="10" /></strong>
</td>
<td class="p-3">
<Potong :teks="payment.resident_name" :maks="20" />
                            </td>
                            <td class="mid p-3">{{ periode(payment.period) }}</td>
                            <td class="num p-3">{{ rupiah(payment.amount) }}</td>
                            <td class="mid p-3">
                                {{
                                    payment.method === 'cash'
                                        ? 'Tunai'
                                        : 'Transfer'
                                }}
                            </td>
                            <td class="p-3">
                                <StatusBadge :status="payment.status" />
</td>
<td class="p-3">
<template v-if="payment.note"><Potong :teks="payment.note" :maks="30" /></template>
<span v-else class="kosong">-</span>
                            </td>
                            <td class="p-3">
                                <Link :href="`${daftar}/${payment.id}/payments`" class="icon-action" title="Lihat detail" aria-label="Lihat detail pembayaran"><Eye class="size-4" /></Link>
                                <a v-if="payment.status === 'confirmed'" :href="`/api/kos/${kosId}/payments/${payment.id}/receipt`" target="_blank" rel="noopener noreferrer" class="icon-action ml-1.5" title="Kwitansi" aria-label="Unduh kwitansi"><ReceiptText class="size-4" /></a>
</td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td
                                colspan="9"
                                class="p-6 text-center text-muted-foreground"
                            ><DataKosong :ikon="Wallet">Belum ada pembayaran masuk.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
        </section>
    </main>
    <main v-else-if="detailBayar" class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="`${daftar}/payments`" :jejak="[{ label: bayar ? `Pembayaran ${bayar.resident_name}` : 'Detail pembayaran' }]" />
        <Flash v-model="error" tone="bad" />
        <section class="w-full space-y-5 rounded-xl border bg-card p-6">
            <p v-if="!bayar" class="text-sm text-muted-foreground">Pembayaran tidak ditemukan.</p>
            <template v-else>
                <h2 class="text-lg font-semibold">Pembayaran {{ bayar.resident_name }}</h2>
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div v-for="[label, value] in [
                        ['Kamar', bayar.room_number], ['Periode', periode(bayar.period)],
                        ['Nominal', rupiah(bayar.amount)], ['Metode', bayar.method === 'cash' ? 'Tunai' : 'Transfer'],
                        ['Dikirim', `${tanggal(bayar.created_at)}, ${jam(bayar.created_at)}`],
                        ['Status', bayar.status === 'pending' ? 'Menunggu' : bayar.status === 'confirmed' ? 'Terkonfirmasi' : 'Ditolak'],
                        ['Catatan', bayar.note || '-'],
                    ]" :key="String(label)">
                        <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                        <dd class="mt-0.5 break-words">{{ value }}</dd>
                    </div>
                </dl>
                <div class="flex flex-wrap justify-end gap-2 border-t pt-4 text-sm">
                    <a v-if="bayar.has_proof" :href="`/api/kos/${kosId}/payments/${bayar.id}/proof`" target="_blank" rel="noopener noreferrer" class="rounded-full border px-5 py-2">Lihat bukti</a>
                    <a v-if="bayar.status === 'confirmed'" :href="`/api/kos/${kosId}/payments/${bayar.id}/receipt`" target="_blank" rel="noopener noreferrer" class="rounded-full bg-primary px-5 py-2 text-primary-foreground">Kwitansi</a>
                    <template v-if="bayar.status === 'pending'">
                        <button type="button" :disabled="busy" class="rounded-full border border-destructive/50 px-5 py-2 text-destructive disabled:opacity-50" @click="decidePayment(bayar, false)">Tolak</button>
                        <button type="button" :disabled="busy" class="rounded-full bg-primary px-5 py-2 text-primary-foreground disabled:opacity-50" @click="decidePayment(bayar, true)">Konfirmasi</button>
                    </template>
                </div>
            </template>
        </section>
        <Grafik v-if="bayar" judul="Riwayat pembayaran" :data="grafikBayar" :nama="['Dibayar']" uang />
    </main>
    <main v-else class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="daftar" :jejak="[{ label: `${actionMode === 'cash' ? 'Pembayaran tunai' : 'Keringanan'} ${selectedInvoice ? `${selectedInvoice.resident_name}` : ''}` }]" />
        <Flash v-model="error" tone="bad" />
        <section class="w-full space-y-5 rounded-xl border bg-card p-6">
            <p v-if="!selectedInvoice" class="text-sm text-muted-foreground">Tagihan tidak ditemukan.</p>
            <template v-else>
                <header class="border-b pb-4">
                    <h2 class="text-lg font-semibold">{{ actionMode === 'cash' ? 'Catat pembayaran tunai' : 'Keringanan tagihan' }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Kamar {{ selectedInvoice.room_number }} · {{ selectedInvoice.resident_name }} · Sisa {{ rupiah(selectedInvoice.remaining) }}</p>
                </header>
                <form
                v-if="selectedInvoice && actionMode === 'cash'"
                class="grid gap-3 "
                @submit.prevent="recordCash"
            >
                <label class="grid gap-1 text-sm">
                    Nominal (Rp)
                    <InputRupiah
                        v-model="cashAmount"
                        :max="selectedInvoice.remaining"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Catatan
                    <input
                        v-model="cashNote"
                        maxlength="255"
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Bukti pembayaran (JPG, PNG, WEBP, atau PDF, maks. 5 MB)
                    <input
                        type="file"
                        required
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        class="rounded-md border bg-background p-2"
                        @change="cashProof = ($event.target as HTMLInputElement).files?.[0] ?? null"
                    />
                </label>
                <div class="flex justify-end gap-2">
<button
                    type="submit"
                    :disabled="busy"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    Simpan tunai
                </button>
                <Link :href="daftar" class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm">Batal</Link>
</div>
            </form>
                <form
                v-if="selectedInvoice && actionMode === 'adjust'"
                class="grid gap-3 "
                @submit.prevent="submitAdjustment"
            >
                <label class="grid gap-1 text-sm">
                    Jenis keringanan
                    <select
                        v-model="adjustmentType" required
                        class="min-h-10 rounded-md border bg-background px-3"
                    >
                        <option value="" disabled>Pilih jenis keringanan</option>
                        <option value="extend">Tunda jatuh tempo</option>
                        <option value="reduce">Kurangi nominal</option>
                        <option value="waive">Putihkan sisa</option>
                    </select>
                </label>
                <label
                    v-if="adjustmentType === 'extend'"
                    class="grid gap-1 text-sm"
                >
                    Tanggal janji bayar
                    <InputTanggal v-model="promisedDate" required />
                </label>
                <label
                    v-if="adjustmentType === 'reduce'"
                    class="grid gap-1 text-sm"
                >
                    Nominal pengurangan (Rp)
                    <InputRupiah
                        v-model="adjustmentAmount"
                        :max="selectedInvoice.remaining"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Alasan
                    <input
                        v-model="adjustmentReason"
                        maxlength="255"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <p
                    v-if="role === 'manager'"
                    class="text-sm text-muted-foreground"
                >
                    Pengelola dapat langsung menunda maksimal 14 hari dari jatuh
                    tempo asli. Jenis dan tanggal lain akan diajukan ke pemilik.
                </p>
                <div class="flex justify-end gap-2">
                    <button
                        type="submit"
                        :disabled="busy"
                        class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                    >
                        Terapkan / ajukan
                    </button>
                    <Link :href="daftar" class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm">Batal</Link>
                </div>
            </form>
            </template>
        </section>
        <Grafik v-if="selectedInvoice" judul="Riwayat tagihan" :data="grafikTagihan" :nama="['Tagihan', 'Terbayar']" uang />
    </main>
</template>
