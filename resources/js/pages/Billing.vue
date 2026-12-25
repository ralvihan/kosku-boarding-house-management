<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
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
const period = ref(new Date().toISOString().slice(0, 7));
const selectedInvoice = ref<Invoice | null>(null);
const actionMode = ref<'cash' | 'adjust'>('cash');
const cashAmount = ref(0);
const cashNote = ref('');
const adjustmentType = ref('extend');
const adjustmentAmount = ref(0);
const promisedDate = ref('');
const adjustmentReason = ref('');
const error = ref('');
const message = ref('');
const busy = ref(false);

const rupiah = (amount: number) => `Rp${amount.toLocaleString('id-ID')}`;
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
        message.value = `${result.created} tagihan baru dibuat. Tagihan yang sudah ada tidak digandakan.`;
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
    adjustmentType.value = 'extend';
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
        await api.post(
            `/kos/${props.kosId}/invoices/${selectedInvoice.value.id}/cash`,
            { amount: cashAmount.value, note: cashNote.value },
        );
        message.value = 'Pembayaran tunai dicatat.';
        selectedInvoice.value = null;
        await load();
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
        message.value =
            result.status === 'approved'
                ? 'Keringanan langsung diterapkan.'
                : 'Pengajuan keringanan menunggu persetujuan pemilik.';
        selectedInvoice.value = null;
        await load();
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
</script>

<template>
    <Head title="Tagihan & pembayaran" />

    <main class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <Link :href="`/dashboard`" class="text-sm underline">
                    Dashboard
                </Link>
                <h1 class="mt-2 text-2xl font-semibold">
                    Tagihan & pembayaran
                </h1>
            </div>
            <Link :href="`/kos/${kosId}/tenancies`" class="text-sm underline">
                Kelola penghuni
            </Link>
        </header>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <p
            v-if="message"
            role="status"
            class="rounded-lg border border-primary/30 bg-primary/10 p-3 text-sm"
        >
            {{ message }}
        </p>

        <section
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-5"
        >
            <label class="grid gap-1 text-sm">
                Periode tagihan
                <input
                    v-model="period"
                    type="month"
                    class="min-h-10 rounded-md border bg-background px-3"
                />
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
                class="min-h-10 rounded-full border px-5 text-sm"
                @click="toggleEnded"
            >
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

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">
                {{ showingEnded ? 'Arsip tagihan' : 'Tagihan penghuni aktif' }}
            </h2>
            <p class="text-sm text-muted-foreground">
                Pembayaran transfer baru mengubah tagihan setelah dikonfirmasi.
                Pembayaran sebagian akan tetap menunjukkan sisa tagihan.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3">Periode</th>
                            <th class="p-3">Kamar / penghuni</th>
                            <th class="p-3">Tagihan</th>
                            <th class="p-3">Dibayar</th>
                            <th class="p-3">Sisa</th>
                            <th class="p-3">Jatuh tempo</th>
                            <th class="p-3">Status</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in invoices"
                            :key="invoice.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3">{{ invoice.period }}</td>
                            <td class="p-3">
                                <strong>{{ invoice.room_number }}</strong>
                                <div>{{ invoice.resident_name }}</div>
                            </td>
                            <td class="p-3">
                                {{ rupiah(invoice.amount) }}
                                <div
                                    v-if="invoice.reduced"
                                    class="text-xs text-muted-foreground"
                                >
                                    Keringanan {{ rupiah(invoice.reduced) }}
                                </div>
                            </td>
                            <td class="p-3">{{ rupiah(invoice.paid) }}</td>
                            <td class="p-3">{{ rupiah(invoice.remaining) }}</td>
                            <td class="p-3">{{ invoice.effective_due }}</td>
                            <td class="p-3">{{ invoiceStatus(invoice) }}</td>
                            <td class="p-3">
                                <button
                                    v-if="
                                        !showingEnded &&
                                        invoice.remaining > 0 &&
                                        [
                                            'unpaid',
                                            'pending_verification',
                                            'partial',
                                        ].includes(invoice.status)
                                    "
                                    type="button"
                                    class="rounded-full border px-3 py-1.5 text-xs disabled:opacity-50"
                                    :disabled="busy"
                                    @click="openCash(invoice)"
                                >
                                    Catat tunai
                                </button>
                                <button
                                    v-if="
                                        !showingEnded &&
                                        invoice.remaining > 0 &&
                                        [
                                            'unpaid',
                                            'pending_verification',
                                            'partial',
                                        ].includes(invoice.status)
                                    "
                                    type="button"
                                    class="ml-1 rounded-full border px-3 py-1.5 text-xs disabled:opacity-50"
                                    :disabled="busy"
                                    @click="openAdjustment(invoice)"
                                >
                                    Keringanan
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!invoices.length">
                            <td
                                colspan="8"
                                class="p-6 text-center text-muted-foreground"
                            >
                                Belum ada tagihan untuk periode ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="selectedInvoice && actionMode === 'cash'"
                class="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1fr_1fr_auto_auto]"
                @submit.prevent="recordCash"
            >
                <label class="grid gap-1 text-sm">
                    Nominal (Rp)
                    <input
                        v-model.number="cashAmount"
                        type="number"
                        min="1"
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
                <button
                    type="submit"
                    :disabled="busy"
                    class="min-h-10 self-end rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    Simpan tunai
                </button>
                <button
                    type="button"
                    class="min-h-10 self-end rounded-full border px-5 text-sm"
                    @click="selectedInvoice = null"
                >
                    Batal
                </button>
            </form>

            <form
                v-if="selectedInvoice && actionMode === 'adjust'"
                class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2"
                @submit.prevent="submitAdjustment"
            >
                <label class="grid gap-1 text-sm">
                    Jenis keringanan
                    <select
                        v-model="adjustmentType"
                        class="min-h-10 rounded-md border bg-background px-3"
                    >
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
                    <input
                        v-model="promisedDate"
                        type="date"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label
                    v-if="adjustmentType === 'reduce'"
                    class="grid gap-1 text-sm"
                >
                    Nominal pengurangan (Rp)
                    <input
                        v-model.number="adjustmentAmount"
                        type="number"
                        min="1"
                        :max="selectedInvoice.remaining"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm sm:col-span-2">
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
                    class="text-sm text-muted-foreground sm:col-span-2"
                >
                    Pengelola dapat langsung menunda maksimal 14 hari dari jatuh
                    tempo asli. Jenis dan tanggal lain akan diajukan ke pemilik.
                </p>
                <div class="flex gap-2 sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="busy"
                        class="min-h-10 rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                    >
                        Terapkan / ajukan
                    </button>
                    <button
                        type="button"
                        class="min-h-10 rounded-full border px-5 text-sm"
                        @click="selectedInvoice = null"
                    >
                        Batal
                    </button>
                </div>
            </form>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Pengajuan keringanan</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[700px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3">Tagihan</th>
                            <th class="p-3">Jenis</th>
                            <th class="p-3">Permintaan</th>
                            <th class="p-3">Alasan</th>
                            <th class="p-3">Status</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="adjustment in adjustments"
                            :key="adjustment.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3">
                                {{ adjustment.period }} · kamar
                                {{ adjustment.room_number }}
                                <div>{{ adjustment.resident_name }}</div>
                            </td>
                            <td class="p-3">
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
                                        ? adjustment.promised_date
                                        : rupiah(adjustment.amount)
                                }}
                            </td>
                            <td class="p-3">
                                {{ adjustment.reason }}
                                <div class="text-xs text-muted-foreground">
                                    Diajukan {{ adjustment.requested_by }}
                                </div>
                            </td>
                            <td class="p-3">
                                {{
                                    adjustment.status === 'pending'
                                        ? 'Menunggu'
                                        : adjustment.status === 'approved'
                                          ? 'Disetujui'
                                          : 'Ditolak'
                                }}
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
                            </td>
                        </tr>
                        <tr v-if="!adjustments.length">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                Belum ada pengajuan keringanan.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Pembayaran masuk</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[750px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3">Tanggal</th>
                            <th class="p-3">Kamar / penghuni</th>
                            <th class="p-3">Tagihan</th>
                            <th class="p-3">Nominal</th>
                            <th class="p-3">Metode</th>
                            <th class="p-3">Status / catatan</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="payment in payments"
                            :key="payment.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3">
                                {{ payment.created_at.slice(0, 16) }}
                            </td>
                            <td class="p-3">
                                <strong>{{ payment.room_number }}</strong>
                                <div>{{ payment.resident_name }}</div>
                            </td>
                            <td class="p-3">{{ payment.period }}</td>
                            <td class="p-3">{{ rupiah(payment.amount) }}</td>
                            <td class="p-3">
                                {{
                                    payment.method === 'cash'
                                        ? 'Tunai'
                                        : 'Transfer'
                                }}
                            </td>
                            <td class="p-3">
                                {{
                                    payment.status === 'pending'
                                        ? 'Menunggu'
                                        : payment.status === 'confirmed'
                                          ? 'Terkonfirmasi'
                                          : 'Ditolak'
                                }}
                                <div
                                    v-if="payment.note"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ payment.note }}
                                </div>
                            </td>
                            <td class="p-3">
                                <div class="flex flex-wrap gap-2">
                                    <a
                                        v-if="payment.has_proof"
                                        :href="`/api/kos/${kosId}/payments/${payment.id}/proof`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-full border px-3 py-1.5 text-xs"
                                    >
                                        Lihat bukti
                                    </a>
                                    <template
                                        v-if="payment.status === 'pending'"
                                    >
                                        <button
                                            type="button"
                                            :disabled="busy"
                                            class="rounded-full bg-primary px-3 py-1.5 text-xs text-primary-foreground disabled:opacity-50"
                                            @click="
                                                decidePayment(payment, true)
                                            "
                                        >
                                            Konfirmasi
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="busy"
                                            class="rounded-full border border-destructive/50 px-3 py-1.5 text-xs text-destructive disabled:opacity-50"
                                            @click="
                                                decidePayment(payment, false)
                                            "
                                        >
                                            Tolak
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!payments.length">
                            <td
                                colspan="7"
                                class="p-6 text-center text-muted-foreground"
                            >
                                Belum ada pembayaran masuk.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
