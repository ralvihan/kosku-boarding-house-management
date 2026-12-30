<script setup>
import { SearchX } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Jejak from '@/components/Jejak.vue';
import Potong from '@/components/kosku/Potong.vue';
import Flash from '@/components/kosku/Flash.vue';
import InputRupiah from '@/components/kosku/InputRupiah.vue';
import { konfirmasi } from '@/services/konfirmasi';
import { useSection } from '@/composables/useSection';
import { computed, onMounted, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { sessionApi as api } from '@/services/sessionApi';
import { rupiah, roomStatusLabel } from '@/services/format';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import DataTable from '@/components/kosku/DataTable.vue';

const props = defineProps({
    kosId: { type: Number, required: true },
    kosName: { type: String, required: true },
    role: { type: String, required: true },
    roomTypes: { type: Array, required: true },
    rooms: { type: Array, required: true },
});

const isOwner = computed(() => props.role === 'owner');
const types = ref(props.roomTypes);
const rooms = ref(props.rooms);
const error = ref('');
const path = usePage().url.split('?')[0];
const editId = Number(path.match(/\/types\/(\d+)\/edit$/)?.[1]) || null;
const editing = editId ? props.roomTypes.find((t) => t.id === editId) : null;
// 'type' = form tambah/ubah tipe, 'room' = form tambah kamar, null = daftar.
const mode = editId || path.endsWith('/types/create') ? 'type' : path.endsWith('/create') ? 'room' : null;
const slug = usePage().props.currentKos?.slug ?? props.kosId;
const fields = ['name', 'price_monthly', 'price_daily', 'price_weekly', 'price_yearly', 'size_m2'];
const typeForm = reactive(Object.fromEntries(fields.map((f) => [f, editing?.[f] ?? (f === 'name' ? '' : null)])));
const roomForm = reactive({ room_type_id: '', number: '', floor: null });
const typeFilters = computed(() =>
    types.value.map((type) => ({ value: type.name, label: type.name })),
);

async function load() {
    try {
        [types.value, rooms.value] = await Promise.all([
            api.get(`/kos/${props.kosId}/room-types`),
            api.get(`/kos/${props.kosId}/rooms`),
        ]);
    } catch (e) {
        error.value = e.message;
    }
}

async function run(fn) {
    error.value = '';
    try {
        await fn();
        await load();
    } catch (e) {
        error.value = e.message;
    }
}

const saveType = () =>
    run(async () => {
        const data = {
            name: typeForm.name,
            price_monthly: typeForm.price_monthly,
            price_daily: typeForm.price_daily || null,
            price_weekly: typeForm.price_weekly || null,
            price_yearly: typeForm.price_yearly || null,
            size_m2: typeForm.size_m2 === '' ? null : typeForm.size_m2,
        };
        if (editId) await api.put(`/kos/${props.kosId}/room-types/${editId}`, data);
        else await api.post(`/kos/${props.kosId}/room-types`, data);
        router.visit(`/properties/${slug}/rooms/types`);
    });

async function deleteType(type) {
    if (type.room_count > 0) {
        error.value = 'Tipe kamar yang masih dipakai kamar tidak bisa dihapus.';
        return;
    }
    if (!await konfirmasi(`Hapus tipe kamar "${type.name}"?`)) return;
    run(() => api.delete(`/kos/${props.kosId}/room-types/${type.id}`));
}

const addRoom = () =>
    run(async () => {
        await api.post(`/kos/${props.kosId}/rooms`, {
            room_type_id: roomForm.room_type_id,
            number: roomForm.number,
            floor:
                roomForm.floor === null || roomForm.floor === ''
                    ? null
                    : roomForm.floor,
        });
        router.visit(`/properties/${slug}/rooms`);
    });

const setStatus = (r, status) =>
    run(() => api.patch(`/kos/${props.kosId}/rooms/${r.id}`, { status }));

onMounted(load);

const section = useSection();
</script>

<template>
    <Head :title="`Kamar · ${props.kosName} · KosKu`" />
    <main class="mx-auto w-full max-w-none space-y-5 p-4 md:p-8">
        <Jejak v-if="isOwner && mode === 'type'" :href="`/properties/${slug}/rooms/types`" :jejak="[{ label: 'Tipe kamar', href: `/properties/${slug}/rooms/types` }, { label: editId ? `Ubah tipe ${editing?.name ?? ''}` : 'Tambah tipe kamar' }]" />
        <Jejak v-if="mode === 'room'" :href="`/properties/${slug}/rooms`" :jejak="[{ label: 'Tambah kamar' }]" />
        <Flash v-model="error" tone="bad" />

        <div v-if="isOwner && (mode === 'type' || (!mode && section === 'tipe'))" class="space-y-3 rounded-xl border bg-card p-5">
            <template v-if="mode === 'type'">
<h2 class="font-semibold">{{ editId ? 'Ubah tipe kamar' : 'Tambah tipe kamar' }}</h2>
</template>
<template v-else>
<div class="flex items-center justify-between gap-3">
<h2 class="font-semibold">Tipe kamar</h2>
<Link :href="`/properties/${slug}/rooms/types/create`" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Tambah tipe</Link>
</div>
</template>
            <p v-if="editId && !editing" class="muted">Tipe kamar tidak ditemukan.</p>
            <form v-else-if="mode === 'type'" class="form-grid" @submit.prevent="saveType">
                <label
                    ><span
                        >Nama tipe<span class="required-mark" aria-hidden="true"
                            >*</span
                        ></span
                    > <input
                        v-model="typeForm.name"
                        required
                        maxlength="100"
                        placeholder="Standar / AC / Kamar mandi dalam"
                /></label>
                <label
                    ><span
                        >Harga per bulan (Rp)<span
                            class="required-mark"
                            aria-hidden="true"
                            >*</span
                        ></span
                    > <InputRupiah
                        v-model="typeForm.price_monthly"
                        required
                /></label>
                <label
                    >Harga per hari (Rp, opsional)
                    <InputRupiah v-model="typeForm.price_daily" placeholder="Contoh: 75000"
                /></label>
                <label
                    >Harga per minggu (Rp, opsional)
                    <InputRupiah v-model="typeForm.price_weekly" placeholder="Contoh: 400000"
                /></label>
                <label
                    >Harga per tahun (Rp, opsional)
                    <InputRupiah v-model="typeForm.price_yearly" placeholder="Contoh: 15000000"
                /></label>
                <label
                    >Luas (m²)
                    <input data-isi="desimal"
                        v-model.number="typeForm.size_m2"
                        type="number"
                        min="0"
                        step="0.5"
                /></label>
                <div class="row">
                    <button class="btn btn-primary">{{ editId ? 'Simpan perubahan' : 'Tambah tipe' }}</button>
                    <Link :href="`/properties/${slug}/rooms/types`" class="btn">Batal</Link>
                </div>
                <p v-if="editId" class="muted small" style="grid-column: 1 / -1; margin: 0">
                    Harga baru dipakai untuk sewa berikutnya; harga sewa dan tagihan yang sudah dibuat tidak berubah.
                </p>
            </form>
            <DataTable v-if="!mode"
                :items="types"
                search-placeholder="Cari nama tipe, harga, atau ukuran kamar..."
                :search-keys="[
                    'name',
                    'price_monthly',
                    'size_m2',
                    'room_count',
                ]"
                filter-key="name"
                :filters="typeFilters"
            >
                <template #default="{ items: pageItems }">
                    <div class="table-wrap" style="margin-top: 1rem">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tipe</th>
                                    <th class="num">Harga / bulan</th>
                                    <th class="mid">Luas</th>
                                    <th class="mid">Jumlah kamar</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="t in pageItems" :key="t.id">
                                    <td><Potong :teks="t.name" :maks="20" /></td>
                                    <td class="num">{{ rupiah(t.price_monthly) }}</td>
                                    <td class="mid">
                                        {{
                                            t.size_m2 ? t.size_m2 + ' m²' : '-'
                                        }}
                                    </td>
                                    <td class="mid">{{ t.room_count }}</td>
                                    <td>
                                        <div class="table-actions">
                                            <Link
                                                :href="`/properties/${slug}/rooms/types/${t.id}/edit`"
                                                class="icon-action"
                                                :title="`Ubah ${t.name}`"
                                                :aria-label="`Ubah ${t.name}`"
                                            >
                                                <svg
                                                    viewBox="0 0 24 24"
                                                    aria-hidden="true"
                                                >
                                                    <path
                                                        d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"
                                                    />
                                                </svg>
                                            </Link><button
                                                type="button"
                                                class="icon-action danger"
                                                :disabled="t.room_count > 0"
                                                :title="
                                                    t.room_count > 0
                                                        ? 'Tipe masih digunakan kamar'
                                                        : `Hapus ${t.name}`
                                                "
                                                :aria-label="
                                                    t.room_count > 0
                                                        ? `${t.name} masih digunakan kamar`
                                                        : `Hapus ${t.name}`
                                                "
                                                @click="deleteType(t)"
                                            >
                                                <svg
                                                    viewBox="0 0 24 24"
                                                    aria-hidden="true"
                                                >
                                                    <path
                                                        d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"
                                                    />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!pageItems.length">
                                    <td colspan="5" class="muted"><DataKosong :ikon="SearchX">Tidak ada tipe kamar sesuai pencarian.</DataKosong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </DataTable>
        </div>

        <div v-if="mode === 'room' || (!mode && (section !== 'tipe' || !isOwner))" class="space-y-3 rounded-xl border bg-card p-5">
            <template v-if="mode === 'room'">
<h2 class="font-semibold">Tambah kamar</h2>
</template>
<template v-else>
<div class="flex items-center justify-between gap-3">
<h2 class="font-semibold">Kamar</h2>
<Link :href="`/properties/${slug}/rooms/create`" class="rounded-full bg-primary px-5 py-2 text-sm font-medium text-primary-foreground">Tambah kamar</Link>
</div>
</template>
            <template v-if="mode === 'room'">
<p v-if="!types.length" class="muted">
                Tambahkan tipe kamar dulu (oleh pemilik) sebelum membuat kamar.
            </p>
            <form v-else class="form-grid" @submit.prevent="addRoom">
                <label
                    ><span
                        >Tipe<span class="required-mark" aria-hidden="true"
                            >*</span
                        ></span
                    >
                    <select v-model="roomForm.room_type_id" required>
                        <option value="" disabled>Pilih tipe</option>
                        <option v-for="t in types" :key="t.id" :value="t.id">
                            {{ t.name }} · {{ rupiah(t.price_monthly) }}
                        </option>
                    </select>
                </label>
                <label
                    ><span
                        >Nomor kamar<span
                            class="required-mark"
                            aria-hidden="true"
                            >*</span
                        ></span
                    > <input v-model="roomForm.number" required maxlength="20"
                /></label>
                <label
                    >Lantai
                    <input data-isi="angka" v-model.number="roomForm.floor" type="number"
                /></label>
                <button class="btn btn-primary">Tambah kamar</button>
            </form>
</template>
            <DataTable v-if="!mode"
                :items="rooms"
                search-placeholder="Cari nomor kamar, tipe, penghuni, atau status..."
                :search-keys="[
                    'number',
                    'type_name',
                    'floor',
                    'resident_name',
                    'status',
                ]"
                filter-key="status"
                :filters="[
                    { value: 'available', label: 'Kosong' },
                    { value: 'occupied', label: 'Terisi' },
                    { value: 'maintenance', label: 'Perbaikan' },
                ]"
            >
                <template #default="{ items: pageItems }">
                    <div class="table-wrap" style="margin-top: 1rem">
                        <table class="table-rata">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Tipe</th>
                                    <th class="mid">Lantai</th>
                                    <th class="mid">Status</th>
                                    <th>Penghuni</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in pageItems" :key="r.id">
                                    <td><strong><Potong :teks="r.number" :maks="10" /></strong></td>
                                    <td><Potong :teks="r.type_name" :maks="20" /></td>
                                    <td class="mid">{{ r.floor ?? '-' }}</td>
                                    <td class="mid">
                                        <span
                                            class="badge"
                                            :class="{
                                                good: r.status === 'occupied',
                                                warn:
                                                    r.status === 'maintenance',
                                            }"
                                            >{{
                                                roomStatusLabel[r.status]
                                            }}</span
                                        >
                                    </td>
                                    <td>
                                        <UserIdentity
                                            v-if="r.resident_name"
                                            :name="r.resident_name"
                                            :avatar-url="r.resident_avatar_url"
                                        /><span v-else class="kosong">-</span>
                                    </td>
                                    <td>
                                        <button
                                            v-if="r.status === 'available'"
                                            class="btn btn-sm"
                                            @click="setStatus(r, 'maintenance')"
                                        >
                                            Tandai perbaikan
                                        </button>
                                        <button
                                            v-else-if="
                                                r.status === 'maintenance'
                                            "
                                            class="btn btn-sm"
                                            @click="setStatus(r, 'available')"
                                        >
                                            Tandai kosong
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!pageItems.length">
                                    <td colspan="6" class="muted"><DataKosong :ikon="SearchX">Tidak ada kamar sesuai pencarian/filter.</DataKosong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </DataTable>
        </div>
    </main>
</template>
