<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Tenancy = {
    id: number;
    room_number: string;
    start_date: string;
    end_date: string | null;
    lease_type: string;
    due_day: number;
    monthly_price: number;
    deposit_amount: number;
    directory_hidden: boolean;
};

type Invoice = {
    id: number;
    period: string;
    amount: number;
    reduced: number;
    paid: number;
    remaining: number;
    effective_due: string;
    status: string;
    overdue: boolean;
    has_pending_payment: boolean;
};

type Payment = {
    id: number;
    period: string;
    amount: number;
    method: string;
    has_proof: boolean;
    status: string;
    note: string | null;
    created_at: string;
};

type TenancyRequest = {
    id: number;
    type: string;
    requested_months: number | null;
    requested_end_date: string | null;
    proposed_price: number | null;
    status: string;
    note: string | null;
    created_at: string;
};

const props = defineProps<{
    kosId: number;
    tenancies: Tenancy[];
    invoices: Invoice[];
    payments: Payment[];
    requests: TenancyRequest[];
}>();
const today = (() => {
    const date = new Date();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
})();
const hidden = ref(props.tenancies.some((tenancy) => tenancy.directory_hidden));
const invoices = ref([...props.invoices]);
const payments = ref([...props.payments]);
const requests = ref([...props.requests]);
const error = ref('');
const message = ref('');
const saving = ref(false);
const payingInvoiceId = ref<number | null>(null);
const paymentAmount = ref(0);
const proofFile = ref<File | null>(null);
const uploading = ref(false);
const requestType = ref(
    props.tenancies[0]?.lease_type === 'fixed' ? 'renew' : 'checkout',
);
const requestMonths = ref(3);
const requestedEndDate = ref(today);
const submittingRequest = ref(false);

const rupiah = (amount: number) => `Rp${amount.toLocaleString('id-ID')}`;

function chooseProof(event: Event) {
    proofFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function startPayment(invoice: Invoice) {
    payingInvoiceId.value = invoice.id;
    paymentAmount.value = invoice.remaining;
    proofFile.value = null;
    error.value = '';
    message.value = '';
}

async function submitPayment(invoice: Invoice) {
    if (!proofFile.value) {
        error.value = 'Pilih bukti transfer terlebih dahulu.';
        return;
    }

    error.value = '';
    message.value = '';
    uploading.value = true;
    try {
        const form = new FormData();
        form.append('amount', String(paymentAmount.value));
        form.append('proof', proofFile.value);
        await api.upload(
            `/kos/${props.kosId}/my/invoices/${invoice.id}/pay`,
            form,
        );
        message.value =
            'Bukti pembayaran terkirim. Tagihan berubah setelah pembayaran dikonfirmasi pengelola.';
        payingInvoiceId.value = null;
        proofFile.value = null;
        const [invoiceResult, paymentResult] = await Promise.all([
            api.get(`/kos/${props.kosId}/my/invoices`),
            api.get(`/kos/${props.kosId}/my/payments`),
        ]);
        invoices.value = invoiceResult;
        payments.value = paymentResult;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Bukti pembayaran gagal dikirim.';
    } finally {
        uploading.value = false;
    }
}

async function submitRequest() {
    error.value = '';
    message.value = '';
    submittingRequest.value = true;
    try {
        await api.post(`/kos/${props.kosId}/my/requests`, {
            type: requestType.value,
            months: requestType.value === 'renew' ? requestMonths.value : null,
            end_date:
                requestType.value === 'checkout'
                    ? requestedEndDate.value
                    : null,
        });
        message.value = 'Pengajuan terkirim ke pengelola.';
        requests.value = await api.get(`/kos/${props.kosId}/my/requests`);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengajuan gagal dikirim.';
    } finally {
        submittingRequest.value = false;
    }
}
async function saveVisibility() {
    error.value = '';
    message.value = '';
    saving.value = true;
    try {
        await api.patch(`/kos/${props.kosId}/my/directory-visibility`, {
            hidden: hidden.value,
        });
        message.value = hidden.value
            ? 'Namamu disembunyikan dari direktori penghuni.'
            : 'Namamu ditampilkan di direktori penghuni.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengaturan privasi gagal disimpan.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Head title="Sewa saya" />

    <main class="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-8">
        <header>
            <Link :href="`/kos/${kosId}/residents`" class="text-sm underline">
                Direktori penghuni
            </Link>
            <h1 class="mt-3 text-2xl font-semibold">Sewa saya</h1>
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
            v-for="tenancy in tenancies"
            :key="tenancy.id"
            class="space-y-2 rounded-xl border bg-card p-5"
        >
            <h2 class="font-semibold">Kamar {{ tenancy.room_number }}</h2>
            <p class="text-sm text-muted-foreground">
                Mulai {{ tenancy.start_date }} ·
                {{
                    tenancy.lease_type === 'monthly'
                        ? 'Bulanan'
                        : `Berakhir ${tenancy.end_date ?? '—'}`
                }}
            </p>
            <p class="text-sm">
                Rp{{ tenancy.monthly_price.toLocaleString('id-ID') }} per bulan
                · jatuh tempo tanggal {{ tenancy.due_day }}
            </p>
            <p v-if="tenancy.deposit_amount" class="text-sm">
                Deposit Rp{{ tenancy.deposit_amount.toLocaleString('id-ID') }}
            </p>
        </section>

        <p
            v-if="tenancies.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Tidak ada sewa aktif untuk akun ini.
        </p>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Tagihan saya</h2>
            <article
                v-for="invoice in invoices"
                :key="invoice.id"
                class="space-y-3 rounded-lg border p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-medium">
                            Periode {{ invoice.period }}
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            Jatuh tempo {{ invoice.effective_due }}
                            <span v-if="invoice.overdue">· Terlambat</span>
                        </p>
                    </div>
                    <span class="text-sm">
                        {{
                            invoice.has_pending_payment ||
                            invoice.status === 'pending_verification'
                                ? 'Menunggu verifikasi'
                                : invoice.status === 'paid'
                                  ? 'Lunas'
                                  : invoice.status === 'partial'
                                    ? 'Dibayar sebagian'
                                    : invoice.status === 'waived'
                                      ? 'Dipotong penuh'
                                      : invoice.status === 'cancelled'
                                        ? 'Dibatalkan'
                                        : invoice.overdue
                                          ? 'Terlambat'
                                          : 'Belum dibayar'
                        }}
                    </span>
                </div>
                <div class="grid gap-1 text-sm sm:grid-cols-3">
                    <p>Total: {{ rupiah(invoice.amount) }}</p>
                    <p>Dibayar: {{ rupiah(invoice.paid) }}</p>
                    <p>Sisa: {{ rupiah(invoice.remaining) }}</p>
                </div>
                <p v-if="invoice.reduced" class="text-sm text-muted-foreground">
                    Keringanan: {{ rupiah(invoice.reduced) }}
                </p>

                <button
                    v-if="
                        invoice.remaining > 0 &&
                        !['waived', 'cancelled'].includes(invoice.status)
                    "
                    type="button"
                    class="min-h-9 rounded-full border px-4 text-sm"
                    @click="startPayment(invoice)"
                >
                    Kirim bukti transfer
                </button>
                <form
                    v-if="payingInvoiceId === invoice.id"
                    class="grid gap-3 rounded-lg bg-muted/40 p-3 sm:grid-cols-2"
                    @submit.prevent="submitPayment(invoice)"
                >
                    <label class="grid gap-1 text-sm">
                        Nominal (maks. {{ rupiah(invoice.remaining) }})
                        <input
                            v-model.number="paymentAmount"
                            type="number"
                            min="1"
                            :max="invoice.remaining"
                            required
                            class="min-h-10 rounded-md border bg-background px-3"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Bukti transfer (JPG, PNG, WEBP, PDF; maks. 5 MB)
                        <input
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                            required
                            @change="chooseProof"
                        />
                    </label>
                    <div class="flex gap-2 sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="uploading"
                            class="min-h-9 rounded-full bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50"
                        >
                            {{ uploading ? 'Mengirim…' : 'Kirim pembayaran' }}
                        </button>
                        <button
                            type="button"
                            class="min-h-9 rounded-full border px-4 text-sm"
                            @click="payingInvoiceId = null"
                        >
                            Batal
                        </button>
                    </div>
                </form>
            </article>
            <p
                v-if="invoices.length === 0"
                class="text-sm text-muted-foreground"
            >
                Belum ada tagihan untuk sewa aktif.
            </p>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Riwayat pembayaran</h2>
            <ul v-if="payments.length" class="divide-y">
                <li
                    v-for="payment in payments"
                    :key="payment.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                >
                    <div>
                        <p class="font-medium">
                            {{ payment.period }} ·
                            {{ rupiah(payment.amount) }} ·
                            {{
                                payment.method === 'cash' ? 'Tunai' : 'Transfer'
                            }}
                        </p>
                        <p class="text-muted-foreground">
                            {{
                                payment.status === 'pending'
                                    ? 'Menunggu konfirmasi'
                                    : payment.status === 'confirmed'
                                      ? 'Terkonfirmasi'
                                      : 'Ditolak'
                            }}
                            · {{ payment.created_at.slice(0, 16) }}
                        </p>
                        <p v-if="payment.note" class="text-muted-foreground">
                            {{ payment.note }}
                        </p>
                    </div>
                    <a
                        v-if="payment.has_proof"
                        :href="`/api/kos/${kosId}/payments/${payment.id}/proof`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline"
                    >
                        Lihat bukti
                    </a>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                Belum ada pembayaran.
            </p>
        </section>

        <section
            v-if="tenancies.length"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <h2 class="font-semibold">Perpanjang atau keluar</h2>
            <form
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="submitRequest"
            >
                <label class="grid gap-1 text-sm">
                    Pengajuan
                    <select
                        v-model="requestType"
                        class="min-h-10 rounded-md border bg-background px-3"
                    >
                        <option
                            v-if="tenancies[0].lease_type === 'fixed'"
                            value="renew"
                        >
                            Perpanjang sewa
                        </option>
                        <option value="checkout">Keluar dari kos</option>
                    </select>
                </label>
                <label
                    v-if="requestType === 'renew'"
                    class="grid gap-1 text-sm"
                >
                    Perpanjangan (bulan)
                    <input
                        v-model.number="requestMonths"
                        type="number"
                        min="1"
                        max="24"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <label
                    v-if="requestType === 'checkout'"
                    class="grid gap-1 text-sm"
                >
                    Tanggal keluar
                    <input
                        v-model="requestedEndDate"
                        type="date"
                        :min="today"
                        required
                        class="min-h-10 rounded-md border bg-background px-3"
                    />
                </label>
                <p
                    v-if="tenancies[0].lease_type !== 'fixed'"
                    class="text-sm text-muted-foreground sm:col-span-2"
                >
                    Sewa bulanan berlanjut otomatis; pengajuan perpanjangan
                    hanya tersedia untuk sewa tetap.
                </p>
                <button
                    type="submit"
                    :disabled="submittingRequest"
                    class="min-h-10 w-fit rounded-full bg-primary px-5 text-sm text-primary-foreground disabled:opacity-50"
                >
                    {{ submittingRequest ? 'Mengirim…' : 'Ajukan' }}
                </button>
            </form>

            <ul v-if="requests.length" class="divide-y">
                <li
                    v-for="request in requests"
                    :key="request.id"
                    class="py-3 text-sm"
                >
                    <p class="font-medium">
                        {{
                            request.type === 'renew'
                                ? `Perpanjang ${request.requested_months} bulan`
                                : `Keluar tanggal ${request.requested_end_date}`
                        }}
                        ·
                        {{
                            request.status === 'pending'
                                ? 'Menunggu'
                                : request.status === 'approved'
                                  ? 'Disetujui'
                                  : 'Ditolak'
                        }}
                    </p>
                    <p
                        v-if="request.proposed_price"
                        class="text-muted-foreground"
                    >
                        Harga baru: {{ rupiah(request.proposed_price) }}
                    </p>
                    <p v-if="request.note" class="text-muted-foreground">
                        Catatan pengelola: {{ request.note }}
                    </p>
                </li>
            </ul>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Privasi direktori penghuni</h2>
            <label class="flex items-center gap-3 text-sm">
                <input v-model="hidden" type="checkbox" />
                Sembunyikan namaku dari direktori penghuni
            </label>
            <button
                type="button"
                :disabled="saving || tenancies.length === 0"
                class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                @click="saveVisibility"
            >
                Simpan privasi
            </button>
        </section>
    </main>
</template>
