<script setup lang="ts">
import { BedDouble, DoorClosed } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import Grafik from '@/components/Grafik.vue';
import DataTable from '@/components/kosku/DataTable.vue';
import Potong from '@/components/kosku/Potong.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import UndanganPenghuni from '@/components/kosku/UndanganPenghuni.vue';
import { konfirmasi } from '@/services/konfirmasi';
import InputTanggal from '@/components/kosku/InputTanggal.vue';
import { notify } from '@/lib/toast';
import { Eye } from '@lucide/vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { periode, tanggal } from '@/lib/waktu';
import Flash from '@/components/kosku/Flash.vue';
import { rupiah } from '@/services/format';
import { periodOf, rentalPeriods } from '@/lib/kosForm';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { sessionApi as api } from '@/services/sessionApi';

type Tenancy = {
    id: number;
    room_id: number;
    room_number: string;
    resident_name: string;
    resident_avatar_url: string | null;
    resident_email: string;
    start_date: string;
    end_date: string | null;
    days_left: number | null;
    lease_type: string;
    billing_cycle: string;
    due_day: number;
    monthly_price: number;
    deposit_amount: number;
    status: string;
};

type Room = {
    id: number;
    number: string;
    type_name: string;
    status: string;
};

const props = defineProps<{
    kosId: number;
    tenancies: Tenancy[];
    rooms: Room[];
}>();
const tenancies = ref([...props.tenancies]);
const rooms = ref([...props.rooms]);
const error = ref('');
const message = ref('');
const busy = ref(false);
const creating = usePage().url.split('?')[0].endsWith('/create');
const daftar = `/properties/${usePage().props.currentKos?.slug ?? props.kosId}/tenancies`;
// /tenancies/{id}/detail atau /tenancies/{id}/akhiri
const halaman = usePage().url.split('?')[0].match(/\/tenancies\/(\d+)\/(detail|end)$/);
const dipilih = computed(() => tenancies.value.find((t) => t.id === Number(halaman?.[1])) ?? null);
const ending = computed(() => (halaman?.[2] === 'end' && dipilih.value?.status === 'active' ? dipilih.value : null));
const depositChoice = ref('');
const grafik = ref<{ label: string; a: number; b: number }[]>([]);
watch(() => dipilih.value?.id, async (id) => {
    if (!id) return;
    const status = dipilih.value?.status === 'active' ? 'active' : 'ended';
    const list: { tenancy_id: number; period: string; amount: number; paid: number }[] = await api.get(`/kos/${props.kosId}/invoices?tenancy_status=${status}`);
    grafik.value = list.filter((i) => i.tenancy_id === id).sort((x, y) => x.period.localeCompare(y.period)).map((i) => ({ label: periode(i.period), a: i.amount, b: i.paid }));
}, { immediate: true });
const form = reactive({
    room_id: '',
    resident_email: '',
    start_date: (() => {
        const today = new Date();
        const month = String(today.getMonth() + 1).padStart(2, '0');
        const day = String(today.getDate()).padStart(2, '0');
        return `${today.getFullYear()}-${month}-${day}`;
    })(),
    billing_cycle: '',
    lease_type: '',
    months: 1,
    due_day: 5,
    monthly_price: '',
    deposit_amount: 0,
});
const short = computed(() => ['daily', 'weekly'].includes(form.billing_cycle));
const freeRooms = computed(() =>
    rooms.value.filter((room) => room.status === 'available'),
);

async function load() {
    try {
        const [tenancyResult, roomResult] = await Promise.all([
            api.get(`/kos/${props.kosId}/tenancies`),
            api.get(`/kos/${props.kosId}/rooms`),
        ]);
        tenancies.value = tenancyResult;
        rooms.value = roomResult;
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Data penghuni tidak dapat dimuat. Silakan coba kembali.';
    }
}

async function add() {
    error.value = '';
    message.value = '';
    busy.value = true;

    try {
        await api.post(`/kos/${props.kosId}/tenancies`, {
            ...form,
            room_id: Number(form.room_id),
            lease_type: short.value ? 'fixed' : form.lease_type,
            months: short.value || form.lease_type === 'fixed' ? form.months : 0,
            monthly_price:
                form.monthly_price === '' ? null : Number(form.monthly_price),
        });
        message.value =
            'Penghuni berhasil didaftarkan dan tagihan pertama sudah dibuat.';
        Object.assign(form, {
            room_id: '',
            resident_email: '',
            monthly_price: '',
            deposit_amount: 0,
        });
        router.visit(`/properties/${props.kosId}/tenancies`);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Penghuni tidak dapat didaftarkan. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

async function finish() {
    if (!ending.value) return;
    error.value = '';
    message.value = '';
    busy.value = true;

    try {
        const result = await api.post(
            `/kos/${props.kosId}/tenancies/${ending.value.id}/end`,
            {
                deposit_status:
                    ending.value.deposit_amount > 0 ? depositChoice.value : '',
            },
        );
        let teks = result.access_revoked
            ? 'Sewa telah diselesaikan dan akses penghuni dicabut. Kamar kini tersedia.'
            : 'Sewa telah diselesaikan. Kamar kini tersedia.';
        if (result.outstanding_invoices) {
            teks += ` Masih ada ${result.outstanding_invoices} tagihan belum lunas.`;
        }
        notify(teks);
        router.visit(daftar);
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Sewa tidak dapat diselesaikan. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

async function revokeAccess(tenancy: Tenancy) {
    if (
        !await konfirmasi(
            `Cabut akses ${tenancy.resident_name}? Riwayat sewa dan tagihan tetap tersimpan.`,
            'Cabut akses',
        )
    ) {
        return;
    }
    error.value = '';
    message.value = '';
    busy.value = true;

    try {
        await api.delete(`/kos/${props.kosId}/tenancies/${tenancy.id}/access`);
        notify(`Akses ${tenancy.resident_name} telah dicabut. Riwayat sewa dan tagihan tetap tersimpan.`);
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Akses penghuni tidak dapat dicabut. Silakan coba kembali.';
    } finally {
        busy.value = false;
    }
}

const emptyRooms = computed(() =>
    rooms.value.filter(
        (room) => !tenancies.value.some((tenancy) => tenancy.status === 'active' && tenancy.room_id === room.id),
    ),
);

function leaseInfo(tenancy: Tenancy): string {
    const period = periodOf(tenancy.billing_cycle).label;
    if (tenancy.lease_type === 'monthly') return `${period}, lanjut otomatis`;
    const endDate = tenancy.end_date
        ? tanggal(tenancy.end_date)
        : '—';
    const left = tenancy.days_left;

    return `${period}, sampai ${endDate}${
        left === null
            ? ''
            : left < 0
              ? ` (lewat ${Math.abs(left)} hari)`
              : ` (${left} hari lagi)`
    }`;
}


const daftarBaris = computed(() => [
    ...tenancies.value,
    ...emptyRooms.value.map((room) => ({
        id: `kosong-${room.id}`,
        kosong: true,
        room_number: room.number,
        resident_name: '',
        resident_email: '',
        status: room.status,
    })),
]);
</script>

<template>
    <Head title="Kelola penghuni" />

    <main v-if="!halaman" class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak v-if="creating" :href="`/properties/${props.kosId}/tenancies`" :jejak="[{ label: 'Daftarkan penghuni baru' }]" />

        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />

        <section v-if="creating" class="rounded-xl border bg-card p-5">
<h2 class="font-semibold">Daftarkan penghuni baru</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Penghuni harus sudah punya akun KosKu. Masukkan email akunnya.
            </p>
            <div
                v-if="!freeRooms.length"
                class="mt-4 text-sm text-muted-foreground"
            ><DataKosong :ikon="DoorClosed">Tidak ada kamar kosong.</DataKosong></div>
            <form
                v-else
                class="mt-4 grid gap-4 md:grid-cols-2"
                @submit.prevent="add"
            >
                <label class="grid gap-1 text-sm font-medium">
                    Kamar *
                    <select
                        v-model="form.room_id"
                        required
                        class="min-h-10 rounded-md border px-3"
                    >
                        <option value="" disabled>Pilih kamar</option>
                        <option
                            v-for="room in freeRooms"
                            :key="room.id"
                            :value="room.id"
                        >
                            {{ room.number }} · {{ room.type_name }}
                        </option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Email penghuni *
                    <input
                        v-model="form.resident_email"
                        type="email"
                        required
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Tanggal masuk *
                    <InputTanggal v-model="form.start_date" required />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Periode sewa *
                    <select v-model="form.billing_cycle" required class="min-h-10 rounded-md border px-3">
                        <option value="" disabled>Pilih periode sewa</option>
                        <option v-for="period in rentalPeriods" :key="period.value" :value="period.value">{{ period.label }}</option>
                    </select>
                </label>
                <label v-if="!short" class="grid gap-1 text-sm font-medium">
                    Jenis kontrak *
                    <select v-model="form.lease_type" required class="min-h-10 rounded-md border px-3">
                        <option value="" disabled>Pilih jenis kontrak</option>
                        <option value="monthly">Lanjut otomatis</option>
                        <option value="fixed">Berjangka</option>
                    </select>
                </label>
                <label v-if="short || form.lease_type === 'fixed'" class="grid gap-1 text-sm font-medium">
                    Durasi ({{ periodOf(form.billing_cycle).unit }}) *
                    <input data-isi="angka" v-model.number="form.months" type="number" min="1" max="60" required class="min-h-10 rounded-md border px-3" />
                </label>
                <label v-if="!short" class="grid gap-1 text-sm font-medium">
                    Jatuh tempo tiap tanggal *
                    <input data-isi="angka" v-model.number="form.due_day" type="number" min="1" max="28" required class="min-h-10 rounded-md border px-3" />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Harga khusus per periode (kosongkan = harga tipe kamar)
                    <InputRupiah
                        v-model="form.monthly_price"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Deposit (Rp)
                    <InputRupiah
                        v-model="form.deposit_amount"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="busy"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50 justify-self-end md:col-span-2"
                >
                    Daftarkan penghuni
                </button>
            </form>
        </section>


        <UndanganPenghuni v-if="!creating" :kos-id="props.kosId" />

        <section v-if="!creating" class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex items-center justify-between gap-3">
<h2 class="font-semibold">Daftar penghuni</h2>
<Link :href="`/properties/${props.kosId}/tenancies/create`" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Tambah penghuni</Link>
</div>
            <DataTable :items="daftarBaris" :search-keys="['room_number', 'resident_name', 'resident_email']" filter-key="status" :filters="[{ value: 'active', label: 'Aktif' }, { value: 'ended', label: 'Berakhir' }]" search-placeholder="Cari kamar, nama, atau email..." v-slot="{ items: baris }">
<div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="p-3">Kamar</th>
                            <th class="p-3">Penghuni</th>
<th class="p-3">Email</th>
                            <th class="mid p-3">Masuk</th>
                            <th class="p-3">Sewa</th>
                            <th class="num p-3">Harga</th>
                            <th class="mid p-3">Jatuh tempo</th>
                            <th class="mid p-3">Status</th>
                            <th class="p-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="tenancy in baris"
                            :key="tenancy.id"
                            class="border-t"
                        >
                            <template v-if="!tenancy.kosong">
                            <td class="p-3 font-medium">
                                <Potong :teks="tenancy.room_number" :maks="10" />
                            </td>
                            <td class="p-3">
                                <UserIdentity :name="tenancy.resident_name" :avatar-url="tenancy.resident_avatar_url ?? ''" />
</td>
<td class="p-3">
<Potong :teks="tenancy.resident_email" :maks="24" />
                            </td>
                            <td class="mid p-3">{{ tanggal(tenancy.start_date) }}</td>
                            <td class="p-3"><Potong :teks="leaseInfo(tenancy)" :maks="28" /></td>
                            <td class="num p-3">
                                {{ rupiah(tenancy.monthly_price) }}
                            </td>
                            <td class="mid p-3">Tanggal {{ tenancy.due_day }}</td>
                            <td class="mid p-3">
                                <span class="badge" :class="{ good: tenancy.status === 'active' }">{{
                                    tenancy.status === 'active'
                                        ? 'Aktif'
                                        : 'Berakhir'
                                }}</span>
                            </td>
                            <td class="p-3">
                            <Link :href="`${daftar}/${tenancy.id}/detail`" class="icon-action" title="Lihat detail" :aria-label="`Detail ${tenancy.resident_name}`"><Eye class="size-4" /></Link>

                            </td>
                            </template>
                            <template v-else>
                                <td class="p-3 font-medium"><Potong :teks="tenancy.room_number" :maks="10" /></td>
                                <td class="p-3 text-muted-foreground">-</td>
                                <td class="p-3 text-muted-foreground">-</td>
                                <td class="mid p-3 text-muted-foreground">-</td>
                                <td class="p-3 text-muted-foreground">-</td>
                                <td class="num p-3 text-muted-foreground">-</td>
                                <td class="mid p-3 text-muted-foreground">-</td>
                                <td class="mid p-3"><span class="badge" :class="{ warn: tenancy.status === 'maintenance' }">{{ tenancy.status === 'maintenance' ? 'Perbaikan' : 'Kosong' }}</span></td>
                                <td class="p-3 text-muted-foreground">-</td>
                            </template>
                        </tr>
                        <tr v-if="!baris.length">
                            <td colspan="9" class="p-8 text-center text-muted-foreground"><DataKosong :ikon="BedDouble">Belum ada kamar.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
</DataTable>
        </section>
    </main>
    <main v-else class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak :href="daftar" :jejak="[{ label: `${halaman?.[2] === 'end' ? 'Akhiri sewa' : 'Detail'} ${dipilih ? `${dipilih.resident_name}` : ''}` }]" />
        <Flash v-model="error" tone="bad" />
        <section class="w-full space-y-5 rounded-xl border bg-card p-6">
            <p v-if="!dipilih" class="text-sm text-muted-foreground">Data sewa tidak ditemukan.</p>
            <template v-else>
                <header class="border-b pb-4">
                    <h2 class="text-lg font-semibold">{{ halaman?.[2] === 'end' ? 'Akhiri sewa' : 'Detail penghuni' }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Kamar {{ dipilih.room_number }} · {{ dipilih.resident_name }}</p>
                </header>
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div v-for="[label, value] in [
                        ['Email', dipilih.resident_email], ['Status', dipilih.status === 'active' ? 'Aktif' : 'Berakhir'],
                        ['Mulai', tanggal(dipilih.start_date)], ['Selesai', dipilih.end_date ? tanggal(dipilih.end_date) : '-'],
                        ['Sewa', leaseInfo(dipilih)], ['Harga', rupiah(dipilih.monthly_price)],
                        ['Deposit', rupiah(dipilih.deposit_amount)], ['Jatuh tempo', `Tanggal ${dipilih.due_day}`],
                    ]" :key="label">
                        <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                        <dd class="mt-0.5 break-words font-medium">{{ value }}</dd>
                    </div>
                </dl>
                <template v-if="ending">
            
            <p class="text-sm text-muted-foreground">
                Riwayat tagihan tetap tersimpan. Akses penghuni dicabut jika
                tidak ada sewa aktif lain di kos ini.
            </p>
            <label
                v-if="ending.deposit_amount > 0"
                class="grid gap-1 text-sm font-medium"
            >
                Deposit {{ rupiah(ending.deposit_amount) }}
                <select
                    v-model="depositChoice" required
                    class="min-h-10 rounded-md border px-3"
                >
                    <option value="" disabled>Pilih status deposit</option>
                    <option value="refunded">Dikembalikan ke penghuni</option>
                    <option value="forfeited">Hangus</option>
                </select>
            </label>
            <div class="flex gap-2">
                <button
                    type="button"
                    :disabled="busy || (ending.deposit_amount > 0 && !depositChoice)"
                    class="min-h-10 rounded-full border border-destructive px-5 text-sm text-destructive disabled:opacity-50"
                    @click="finish"
                >
                    Akhiri sewa
                </button>
                <Link :href="daftar" class="inline-flex min-h-10 items-center rounded-full border px-5 text-sm">Batal</Link>
            </div>
        </template>
                <Link v-if="halaman?.[2] === 'detail' && dipilih.status === 'active'" :href="`${daftar}/${dipilih.id}/end`" class="inline-flex min-h-10 items-center rounded-full border border-destructive px-5 text-sm text-destructive">Selesaikan sewa</Link>
                <button v-if="halaman?.[2] === 'detail' && dipilih.status === 'ended'" type="button" :disabled="busy" class="inline-flex min-h-10 items-center rounded-full border border-destructive px-5 text-sm text-destructive disabled:opacity-50" @click="revokeAccess(dipilih)">Cabut akses</button>
            </template>
        </section>
        <Grafik v-if="dipilih" judul="Riwayat tagihan" :data="grafik" :nama="['Tagihan', 'Terbayar']" uang />
    </main>
</template>
