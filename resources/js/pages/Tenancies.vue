<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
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
    canViewDirectory: boolean;
}>();
const tenancies = ref([...props.tenancies]);
const rooms = ref([...props.rooms]);
const error = ref('');
const message = ref('');
const busy = ref(false);
const ending = ref<Tenancy | null>(null);
const depositChoice = ref('refunded');
const form = reactive({
    room_id: '',
    resident_email: '',
    start_date: (() => {
        const today = new Date();
        const month = String(today.getMonth() + 1).padStart(2, '0');
        const day = String(today.getDate()).padStart(2, '0');
        return `${today.getFullYear()}-${month}-${day}`;
    })(),
    lease_type: 'monthly',
    months: 6,
    due_day: 5,
    monthly_price: '',
    deposit_amount: 0,
});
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
                : 'Data penghuni gagal dimuat.';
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
            months: form.lease_type === 'fixed' ? form.months : 0,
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
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Penghuni gagal didaftarkan.';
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
        message.value = result.access_revoked
            ? 'Sewa selesai dan akses penghuni dicabut. Kamar kembali kosong.'
            : 'Sewa selesai dan kamar kembali kosong.';
        if (result.outstanding_invoices) {
            message.value += ` Masih ada ${result.outstanding_invoices} tagihan belum lunas.`;
        }
        ending.value = null;
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Sewa gagal diselesaikan.';
    } finally {
        busy.value = false;
    }
}

async function revokeAccess(tenancy: Tenancy) {
    if (
        !window.confirm(
            `Cabut akses ${tenancy.resident_name}? Riwayat sewa dan tagihan tetap tersimpan.`,
        )
    ) {
        return;
    }
    error.value = '';
    message.value = '';
    busy.value = true;

    try {
        await api.delete(`/kos/${props.kosId}/tenancies/${tenancy.id}/access`);
        message.value = `Akses ${tenancy.resident_name} sudah dicabut. Riwayat sewa dan tagihan tetap tersimpan.`;
        await load();
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Akses penghuni gagal dicabut.';
    } finally {
        busy.value = false;
    }
}

function leaseInfo(tenancy: Tenancy): string {
    if (tenancy.lease_type === 'monthly') return 'Bulanan';
    const endDate = tenancy.end_date
        ? new Date(`${tenancy.end_date}T00:00:00`).toLocaleDateString('id-ID')
        : '—';
    const left = tenancy.days_left;

    return `Berjangka · ${endDate}${
        left === null
            ? ''
            : left < 0
              ? ` (lewat ${Math.abs(left)} hari)`
              : ` (${left} hari lagi)`
    }`;
}

function rupiah(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
}
</script>

<template>
    <Head title="Kelola penghuni" />

    <main class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <Link :href="`/kos/${kosId}/rooms`" class="text-sm underline">
                    Kembali ke kamar
                </Link>
                <h1 class="mt-3 text-2xl font-semibold">Kelola penghuni</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Daftarkan sewa, tinjau status penghuni, dan selesaikan
                    kontrak.
                </p>
            </div>
            <Link
                v-if="canViewDirectory"
                :href="`/kos/${kosId}/residents`"
                class="text-sm underline"
            >
                Direktori penghuni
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

        <section class="rounded-xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Daftarkan penghuni baru</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Penghuni harus sudah punya akun KosKu. Masukkan email akunnya.
            </p>
            <p
                v-if="!freeRooms.length"
                class="mt-4 text-sm text-muted-foreground"
            >
                Tidak ada kamar kosong.
            </p>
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
                    <input
                        v-model="form.start_date"
                        type="date"
                        required
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Jenis sewa *
                    <select
                        v-model="form.lease_type"
                        class="min-h-10 rounded-md border px-3"
                    >
                        <option value="monthly">Bulanan</option>
                        <option value="fixed">Kontrak berjangka</option>
                    </select>
                </label>
                <label
                    v-if="form.lease_type === 'fixed'"
                    class="grid gap-1 text-sm font-medium"
                >
                    Durasi (bulan) *
                    <input
                        v-model.number="form.months"
                        type="number"
                        min="1"
                        max="60"
                        required
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Jatuh tempo tiap tanggal *
                    <input
                        v-model.number="form.due_day"
                        type="number"
                        min="1"
                        max="28"
                        required
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Harga khusus (kosongkan = harga tipe kamar)
                    <input
                        v-model="form.monthly_price"
                        type="number"
                        min="1"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Deposit (Rp)
                    <input
                        v-model.number="form.deposit_amount"
                        type="number"
                        min="0"
                        class="min-h-10 rounded-md border px-3"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="busy"
                    class="min-h-10 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground disabled:opacity-50 md:col-span-2"
                >
                    Daftarkan penghuni
                </button>
            </form>
        </section>

        <section
            v-if="ending"
            class="space-y-4 rounded-xl border bg-card p-5"
            role="dialog"
            aria-modal="true"
            aria-labelledby="end-tenancy-title"
        >
            <h2 id="end-tenancy-title" class="text-lg font-semibold">
                Akhiri sewa kamar {{ ending.room_number }} ·
                {{ ending.resident_name }}
            </h2>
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
                    v-model="depositChoice"
                    class="min-h-10 rounded-md border px-3"
                >
                    <option value="refunded">Dikembalikan ke penghuni</option>
                    <option value="forfeited">Hangus</option>
                </select>
            </label>
            <div class="flex gap-2">
                <button
                    type="button"
                    :disabled="busy"
                    class="min-h-10 rounded-full border border-destructive px-5 text-sm text-destructive disabled:opacity-50"
                    @click="finish"
                >
                    Akhiri sewa
                </button>
                <button
                    type="button"
                    class="min-h-10 rounded-full border px-5 text-sm"
                    @click="ending = null"
                >
                    Batal
                </button>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="border-b p-5">
                <h2 class="text-lg font-semibold">Riwayat penghuni</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="p-3">Kamar</th>
                            <th class="p-3">Penghuni</th>
                            <th class="p-3">Masuk</th>
                            <th class="p-3">Sewa</th>
                            <th class="p-3">Harga</th>
                            <th class="p-3">Jatuh tempo</th>
                            <th class="p-3">Status</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="tenancy in tenancies"
                            :key="tenancy.id"
                            class="border-t"
                        >
                            <td class="p-3 font-medium">
                                {{ tenancy.room_number }}
                            </td>
                            <td class="p-3">
                                <span>{{ tenancy.resident_name }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ tenancy.resident_email }}
                                </span>
                            </td>
                            <td class="p-3">{{ tenancy.start_date }}</td>
                            <td class="p-3">{{ leaseInfo(tenancy) }}</td>
                            <td class="p-3">
                                {{ rupiah(tenancy.monthly_price) }}
                            </td>
                            <td class="p-3">tgl {{ tenancy.due_day }}</td>
                            <td class="p-3">
                                {{
                                    tenancy.status === 'active'
                                        ? 'Aktif'
                                        : 'Berakhir'
                                }}
                            </td>
                            <td class="p-3">
                                <button
                                    v-if="tenancy.status === 'active'"
                                    type="button"
                                    class="rounded-full border px-3 py-1 text-xs"
                                    @click="ending = tenancy"
                                >
                                    Selesaikan
                                </button>
                                <button
                                    v-else-if="tenancy.status === 'ended'"
                                    type="button"
                                    class="rounded-full border border-destructive px-3 py-1 text-xs text-destructive"
                                    @click="revokeAccess(tenancy)"
                                >
                                    Cabut akses
                                </button>
                            </td>
                        </tr>
                        <tr v-if="tenancies.length === 0">
                            <td
                                colspan="8"
                                class="p-8 text-center text-muted-foreground"
                            >
                                Belum ada riwayat penghuni.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
