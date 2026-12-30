<script setup>
import { ArrowRightLeft, CalendarClock, DoorOpen, RefreshCw, TicketPercent } from '@lucide/vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import InputTanggal from '@/components/kosku/InputTanggal.vue';
import Jejak from '@/components/Jejak.vue';
import { notify } from '@/lib/toast';
import { periode } from '@/lib/waktu';
import { rupiah } from '@/services/format';
import { sessionApi as api } from '@/services/sessionApi';

const props = defineProps({
    kosId: { type: Number, required: true },
    tenancy: { type: Object, required: true },
    invoices: { type: Array, required: true },
    kembali: { type: String, required: true },
});

const base = `/kos/${props.kosId}`;
const kosong = { invoice: '', date: '', amount: '', reason: '', months: 3, tipe: '', room: '' };
const form = reactive({ jenis: '', ...kosong });
const options = ref([]);
const error = ref('');
const busy = ref(false);
const field = 'min-h-11 w-full rounded-xl border bg-background px-3';

const open = computed(() => props.invoices.filter((i) => ['unpaid', 'partial', 'pending_verification'].includes(i.status)));
const types = computed(() => [...new Map(options.value.map((o) => [o.type_id, o])).values()]);
const rooms = computed(() => options.value.filter((o) => o.type_id === form.tipe));
const keringanan = computed(() => ['extend', 'reduce'].includes(form.jenis));
const pilihan = computed(() => [
    { nilai: 'extend', label: 'Tunda bayar', ikon: CalendarClock, info: 'Minta tambahan waktu untuk membayar tagihan.', bisa: open.value.length > 0 },
    { nilai: 'reduce', label: 'Potongan tagihan', ikon: TicketPercent, info: 'Minta pengurangan nominal tagihan.', bisa: open.value.length > 0 },
    { nilai: 'move', label: 'Pindah kamar', ikon: ArrowRightLeft, info: 'Pindah ke kamar lain yang masih kosong.', bisa: options.value.length > 0 },
    { nilai: 'renew', label: 'Perpanjang sewa', ikon: RefreshCw, info: 'Tambah masa kontrak bulanan.', bisa: props.tenancy.lease_type === 'fixed' && props.tenancy.billing_cycle === 'monthly' },
    { nilai: 'checkout', label: 'Keluar kos', ikon: DoorOpen, info: 'Ajukan tanggal berhenti menyewa.', bisa: true },
].filter((p) => p.bisa));
const terpilih = computed(() => pilihan.value.find((p) => p.nilai === form.jenis));

watch(() => form.jenis, () => {
    Object.assign(form, kosong);
    error.value = '';
});
watch(() => form.tipe, () => (form.room = ''));

async function kirim() {
    busy.value = true;
    error.value = '';
    try {
        if (keringanan.value) {
            await api.post(`${base}/my/invoices/${form.invoice}/adjust`, {
                type: form.jenis,
                promised_date: form.jenis === 'extend' ? form.date : null,
                amount: form.jenis === 'reduce' ? Number(form.amount) : null,
                reason: form.reason,
            });
        } else {
            await api.post(`${base}/my/requests`, {
                type: form.jenis,
                room_id: form.jenis === 'move' ? form.room : null,
                months: form.jenis === 'renew' ? form.months : null,
                end_date: form.jenis === 'checkout' ? form.date : null,
            });
        }
        notify('Pengajuan terkirim. Hasilnya dikabari lewat notifikasi.');
        router.visit(props.kembali);
    } catch (e) {
        error.value = e.message;
        busy.value = false;
    }
}

onMounted(async () => {
    try {
        options.value = await api.get(`${base}/my/room-options`);
    } catch (e) {
        error.value = e.message;
    }
});
</script>

<template>
    <div class="space-y-4">
        <Jejak :href="kembali" :jejak="[{ label: 'Buat pengajuan' }]" />
        <Flash v-model="error" tone="bad" />
        <form class="space-y-4" @submit.prevent="kirim">
            <fieldset class="rounded-3xl border bg-card p-5">
                <legend class="sr-only">Jenis pengajuan</legend>
                <h2 class="font-semibold">Pilih jenis pengajuan</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <label v-for="p in pilihan" :key="p.nilai" class="cursor-pointer rounded-2xl border p-4 hover:border-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary" :class="{ 'border-primary bg-primary/10': form.jenis === p.nilai }">
                        <input v-model="form.jenis" type="radio" name="jenis" :value="p.nilai" required class="sr-only" />
                        <component :is="p.ikon" class="size-5 text-primary" />
                        <span class="mt-3 block font-semibold">{{ p.label }}</span>
                        <span class="mt-1 block text-sm text-muted-foreground">{{ p.info }}</span>
                    </label>
                </div>
            </fieldset>

            <section v-if="terpilih" class="rounded-3xl border bg-card p-5">
                <h2 class="font-semibold">{{ terpilih.label }}</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <template v-if="keringanan">
                        <label class="grid gap-1 text-sm">Tagihan
                            <select v-model="form.invoice" required :class="field">
                                <option value="" disabled>Pilih tagihan</option>
                                <option v-for="i in open" :key="i.id" :value="i.id">{{ periode(i.period) }} (sisa {{ rupiah(i.remaining) }})</option>
                            </select>
                        </label>
                        <label v-if="form.jenis === 'extend'" class="grid gap-1 text-sm">Bayar paling lambat
                            <InputTanggal v-model="form.date" required />
                        </label>
                        <label v-else class="grid gap-1 text-sm">Nominal potongan (Rp)
                            <InputRupiah v-model="form.amount" required :class="field" />
                        </label>
                        <label class="grid gap-1 text-sm sm:col-span-2">Alasan
                            <textarea v-model.trim="form.reason" maxlength="255" required rows="3" class="w-full rounded-xl border bg-background p-3"></textarea>
                        </label>
                    </template>

                    <template v-if="form.jenis === 'move'">
                        <label class="grid gap-1 text-sm">Tipe kamar
                            <select v-model="form.tipe" required :class="field">
                                <option value="" disabled>Pilih tipe</option>
                                <option v-for="t in types" :key="t.type_id" :value="t.type_id">{{ t.type_name }}{{ t.same_type ? ' (tipe sekarang)' : `, ${rupiah(t.price_monthly)}/bulan` }}</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm">Nomor kamar
                            <select v-model="form.room" required :disabled="!form.tipe" :class="field">
                                <option value="" disabled>Pilih nomor</option>
                                <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.number }}</option>
                            </select>
                        </label>
                        <p class="text-sm text-muted-foreground sm:col-span-2">Pindah di tipe yang sama tidak mengubah harga. Kalau ganti tipe, harga baru berlaku untuk tagihan bulan depan.</p>
                    </template>

                    <label v-if="form.jenis === 'renew'" class="grid gap-1 text-sm">Perpanjangan (bulan)
                        <input v-model.number="form.months" data-isi="angka" type="number" min="1" max="24" required :class="field" />
                    </label>

                    <label v-if="form.jenis === 'checkout'" class="grid gap-1 text-sm">Tanggal keluar
                        <InputTanggal v-model="form.date" required />
                    </label>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <Link :href="kembali" class="flex min-h-10 items-center rounded-full border px-5 text-sm">Batal</Link>
                    <button type="submit" :disabled="busy" class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50">{{ busy ? 'Mengirim…' : 'Ajukan' }}</button>
                </div>
            </section>
        </form>
    </div>
</template>
