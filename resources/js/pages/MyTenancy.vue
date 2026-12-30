<script setup lang="ts">
import { DoorOpen, ReceiptText, Wallet } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import DashboardPenghuni from '@/components/kosku/DashboardPenghuni.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import PengajuanDaftar from '@/components/kosku/PengajuanDaftar.vue';
import PengajuanForm from '@/components/kosku/PengajuanForm.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Jejak from '@/components/Jejak.vue';
import { Eye } from '@lucide/vue';
import { nada } from '@/lib/status';
import { tanggal, jam, periode } from '@/lib/waktu';
import Flash from '@/components/kosku/Flash.vue';
import { rupiah } from '@/services/format';
import { periodOf } from '@/lib/kosForm';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Tenancy = {
    id: number;
    room_number: string;
    start_date: string;
    end_date: string | null;
    lease_type: string;
    billing_cycle: string;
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
    roomType: string | null;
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
const error = ref('');
const message = ref('');
const saving = ref(false);
const payingInvoiceId = ref<number | null>(null);
const paymentAmount = ref(0);
const proofFile = ref<File | null>(null);
const uploading = ref(false);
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
        error.value = 'Silakan pilih bukti transfer terlebih dahulu.';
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
            'Bukti pembayaran berhasil dikirim. Status tagihan akan diperbarui setelah dikonfirmasi oleh pengelola.';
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
                : 'Bukti pembayaran tidak dapat dikirim. Silakan coba kembali.';
    } finally {
        uploading.value = false;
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
            ? 'Nama Anda disembunyikan dari direktori penghuni.'
            : 'Nama Anda ditampilkan di direktori penghuni.';
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Pengaturan privasi tidak dapat disimpan. Silakan coba kembali.';
    } finally {
        saving.value = false;
    }
}
const halaman = computed(() => usePage().url.match(/\/my-tenancy(?:\/(\w+))?(?:\/(\d+))?/));
const tabs: Record<string, string> = { bills: 'tagihan', payments: 'pembayaran', requests: 'ajuan', privacy: 'privasi' };
const tab = computed(() => tabs[halaman.value?.[1] ?? ''] ?? 'sewa');
const judul = computed(() => ({ sewa: 'Dashboard', tagihan: 'Tagihan', pembayaran: 'Riwayat bayar', ajuan: 'Pengajuan', privasi: 'Privasi' } as Record<string, string>)[tab.value] ?? 'Dashboard');
const daftar = computed(() => `/properties/${usePage().props.currentKos?.slug ?? props.kosId}/my-tenancy/bills`);
const ajuan = computed(() => daftar.value.replace(/bills$/, 'requests'));
const membuat = computed(() => usePage().url.includes('/my-tenancy/requests/create'));
const dipilih = computed(() => invoices.value.find((i) => i.id === Number(halaman.value?.[2])));
const statusTagihan = (i: Invoice) =>
    i.has_pending_payment || i.status === 'pending_verification' ? 'Menunggu verifikasi'
        : ({ paid: 'Lunas', partial: 'Dibayar sebagian', waived: 'Dipotong penuh', cancelled: 'Dibatalkan' } as Record<string, string>)[i.status] ?? (i.overdue ? 'Terlambat' : 'Belum dibayar');
const nadaTagihan = (i: Invoice) => ({ 'Menunggu verifikasi': 'warn', Lunas: 'good', 'Dipotong penuh': 'good', Terlambat: 'bad' } as Record<string, string>)[statusTagihan(i)] ?? '';
const baris = computed(() => invoices.value.map((i) => ({ ...i, keadaan: statusTagihan(i), bulan: periode(i.period) })));

</script>

<template>
    <Head :title="`${judul} ${(usePage().props.currentKos as { name: string } | null)?.name ?? ''}`" />

    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <DashboardPenghuni v-if="tab === 'sewa' && tenancies.length" :sewa="tenancies[0]" :tipe="roomType" :tagihan="invoices" :pembayaran="payments" />

        <div v-show="tab === 'sewa'"
            v-if="tenancies.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        ><DataKosong :ikon="DoorOpen">Tidak ada sewa aktif untuk akun ini.</DataKosong></div>

        <section v-if="tab === 'tagihan' && !halaman?.[2]" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Tagihan saya</h2>
            <DataTable :items="baris" :search-keys="['bulan', 'keadaan']" filter-key="keadaan" :filters="['Belum dibayar', 'Terlambat', 'Menunggu verifikasi', 'Dibayar sebagian', 'Lunas'].map((v) => ({ value: v, label: v }))" search-placeholder="Cari periode atau status..." v-slot="{ items: tampil }">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-muted-foreground"><tr><th class="p-3">Periode</th><th class="p-3">Jatuh tempo</th><th class="p-3">Total</th><th class="p-3">Sisa</th><th class="p-3">Status</th><th class="p-3 text-right">Aksi</th></tr></thead>
                        <tbody>
                            <tr v-for="i in tampil" :key="i.id" class="border-b last:border-0">
                                <td class="p-3 font-medium">{{ i.bulan }}</td><td class="p-3">{{ tanggal(i.effective_due) }}</td><td class="p-3">{{ rupiah(i.amount) }}</td><td class="p-3">{{ rupiah(i.remaining) }}</td>
                                <td class="p-3"><span class="badge" :class="nadaTagihan(i)">{{ i.keadaan }}</span></td>
                                <td class="p-3 text-right"><Link :href="`${daftar}/${i.id}`" class="icon-action" :aria-label="`Lihat tagihan ${i.bulan}`"><Eye class="size-4" /></Link></td>
                            </tr>
                            <tr v-if="!tampil.length"><td colspan="6" class="p-3 text-center text-muted-foreground"><DataKosong :ikon="ReceiptText">Tidak ada tagihan.</DataKosong></td></tr>
                        </tbody>
                    </table>
                </div>
            </DataTable>
        </section>

        <Jejak v-if="tab === 'tagihan' && halaman?.[2]" :href="daftar" :jejak="[{ label: dipilih ? `Tagihan ${periode(dipilih.period)}` : 'Detail tagihan' }]" />
        <section v-if="tab === 'tagihan' && halaman?.[2]" class="space-y-3 rounded-xl border bg-card p-5">
            <article
                v-for="invoice in dipilih ? [dipilih] : []"
                :key="invoice.id"
                class="space-y-3 rounded-lg border p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-medium">
                            Periode {{ periode(invoice.period) }}
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            Jatuh tempo {{ tanggal(invoice.effective_due) }}
                            <span v-if="invoice.overdue">· Terlambat</span>
                        </p>
                    </div>
                    <span
                        class="badge"
                        :class="
                            invoice.has_pending_payment || invoice.status === 'pending_verification'
                                ? 'warn'
                                : ['paid', 'waived'].includes(invoice.status)
                                  ? 'good'
                                  : invoice.overdue && !['partial', 'cancelled'].includes(invoice.status)
                                    ? 'bad'
                                    : ''
                        "
                    >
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

                <div v-if="invoice.remaining > 0 && !['waived', 'cancelled'].includes(invoice.status) && payingInvoiceId !== invoice.id" class="flex justify-end">
                    <button type="button" class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground" @click="startPayment(invoice)">Kirim bukti transfer</button>
                </div>
                <form
                    v-if="payingInvoiceId === invoice.id"
                    class="grid gap-3 rounded-lg border p-3 sm:grid-cols-2"
                    @submit.prevent="submitPayment(invoice)"
                >
                    <label class="grid gap-1 text-sm">
                        Nominal (maks. {{ rupiah(invoice.remaining) }})
                        <InputRupiah
                            v-model="paymentAmount"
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
                    <div class="flex justify-end gap-2 sm:col-span-2">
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
                v-if="!dipilih"
                class="text-sm text-muted-foreground"
            >
                Tagihan tidak ditemukan.
            </p>
        </section>

        <section v-show="tab === 'pembayaran'" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Riwayat pembayaran</h2>
            <ul v-if="payments.length" class="divide-y">
                <li
                    v-for="payment in payments"
                    :key="payment.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                >
                    <div>
                        <p class="font-medium">
                            {{ periode(payment.period) }} ·
                            {{ rupiah(payment.amount) }} ·
                            {{
                                payment.method === 'cash' ? 'Tunai' : 'Transfer'
                            }}
                        </p>
                        <p class="text-muted-foreground">
                            <span class="badge" :class="nada(payment.status)">{{ payment.status === 'pending' ? 'Menunggu konfirmasi' : payment.status === 'confirmed' ? 'Terkonfirmasi' : 'Ditolak' }}</span>
                            · {{ tanggal(payment.created_at) }} · {{ jam(payment.created_at) }}
                        </p>
                        <p v-if="payment.note" class="text-muted-foreground">
                            {{ payment.note }}
                        </p>
                    </div>
                    <a
                        v-if="payment.status === 'confirmed'"
                        :href="`/api/kos/${kosId}/payments/${payment.id}/receipt`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="ml-auto underline"
                    >
                        Kwitansi
                    </a>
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
            <div v-else class="text-sm text-muted-foreground"><DataKosong :ikon="Wallet">Belum ada pembayaran.</DataKosong></div>
        </section>

        <template v-if="tab === 'ajuan' && tenancies.length">
            <PengajuanForm v-if="membuat" :kos-id="kosId" :tenancy="tenancies[0]" :invoices="invoices" :kembali="ajuan" />
            <PengajuanDaftar v-else :kos-id="kosId" :requests="requests" :buat="`${ajuan}/create`" />
        </template>

        <section v-show="tab === 'privasi'" class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Privasi direktori penghuni</h2>
            <label class="flex items-center gap-3 text-sm">
                <input v-model="hidden" type="checkbox" />
                Sembunyikan namaku dari direktori penghuni
            </label>
            <div class="flex justify-end"><button
                type="button"
                :disabled="saving || tenancies.length === 0"
                class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                @click="saveVisibility"
            >
                Simpan privasi
            </button></div>
        </section>
    </main>
</template>
