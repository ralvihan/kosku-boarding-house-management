<script setup lang="ts">
import { SearchX } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Potong from '@/components/kosku/Potong.vue';
import StatusBadge from '@/components/kosku/StatusBadge.vue';
import UserIdentity from '@/components/kosku/UserIdentity.vue';
import { tanggal } from '@/lib/waktu';
import { Link } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';

defineProps<{ baris: any[] }>();

function dateLabel(value: string) {
    return tanggal(value);
}
</script>

<template>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1000px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-2">Nama kos</th>
                            <th class="mid p-2">Tipe</th>
                            <th class="mid p-2">Terdaftar</th>
                            <th class="p-2">Alamat</th>
                            <th class="p-2">Pemilik</th>
<th class="p-2">Email</th>
                            <th class="p-2">Kontak</th>
                            <th class="mid p-2">Status</th>
                            <th class="mid p-2">Ditampilkan</th>
                            <th class="mid p-2">Pilihan KosKu</th>
                            <th class="mid p-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="kos in baris"
                            :key="kos.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-2">
                                <strong><Potong :teks="kos.name" :maks="24" /></strong>
                            </td>
                            <td class="mid p-2 capitalize">{{ kos.gender_type }}</td>
                            <td class="mid p-2">{{ dateLabel(kos.created_at) }}</td>
                            <td class="p-2">
                                <Potong :teks="kos.address" :maks="32" />
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        [kos.district, kos.city]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </p>
                            </td>
                            <td class="p-2">
                                <template v-if="kos.contact_name"><UserIdentity :name="kos.contact_name" :avatar-url="kos.contact_avatar_url ?? ''" /></template>
<span v-else class="kosong">-</span>
</td>
<td class="p-2">
<template v-if="kos.contact_email"><Potong :teks="kos.contact_email" :maks="24" /></template>
<span v-else class="kosong">-</span>
                            </td>
                            <td class="p-2">
                                <template v-if="kos.contact_phone">{{ kos.contact_phone }}</template>
<span v-else class="kosong">-</span>
                                <p
                                    v-if="
                                        kos.latitude !== null &&
                                        kos.longitude !== null
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ kos.latitude }}, {{ kos.longitude }}
                                </p>
                            </td>
                            <td class="mid p-2">
                                <StatusBadge :status="kos.status" />
                            </td>
                            <td class="mid p-2">
                                {{ kos.is_listed ? 'Ya' : 'Tidak' }}
                            </td>
                            <td class="mid p-2">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs"
                                    :class="
                                        kos.is_featured
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : ''
                                    "
                                >
                                    {{ kos.is_featured ? 'Aktif' : 'Tidak' }}
                                </span>
                            </td>
                            <td class="mid p-2">
                                <Link :href="`/admin/properties/${kos.id}`" class="icon-action" title="Lihat detail" :aria-label="`Lihat detail ${kos.name}`">
                                    <Eye class="size-4" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!baris.length">
                            <td
                                colspan="11"
                                class="p-6 text-center text-muted-foreground"
                            ><DataKosong :ikon="SearchX">Tidak ada kos sesuai pencarian atau filter.</DataKosong></td>
                        </tr>
                    </tbody>
                </table>
            </div>

</template>
