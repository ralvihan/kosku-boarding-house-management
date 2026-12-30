<script setup lang="ts">
import LocationPicker from '@/components/kosku/LocationPicker.vue';
import RepeatableList from '@/components/kosku/RepeatableList.vue';
import { rentalPeriods } from '@/lib/kosForm';
import type { KosFormData } from '@/lib/kosForm';

const form = defineModel<KosFormData>({ required: true });
const field = 'min-h-10 rounded-md border bg-background px-3';
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <label class="grid gap-1 text-sm font-medium">Nama kos *
            <input v-model="form.name" placeholder="Contoh: Kos Melati" required maxlength="150" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Jenis kos *
            <select v-model="form.gender_type" required :class="field">
                <option value="" disabled>Pilih jenis kos</option>
                <option value="putra">Putra</option>
                <option value="putri">Putri</option>
                <option value="campur">Campur</option>
            </select>
        </label>
        <fieldset class="md:col-span-2">
            <legend class="mb-2 text-sm font-medium">Periode sewa yang disediakan *</legend>
            <div class="flex flex-wrap gap-2">
                <label v-for="period in rentalPeriods" :key="period.value" class="flex items-center gap-2 rounded-full border px-4 py-2 text-sm has-checked:border-primary has-checked:bg-primary/10">
                    <input v-model="form.rental_periods" type="checkbox" :value="period.value" />
                    {{ period.label }}
                </label>
            </div>
        </fieldset>
        <label class="grid gap-1 text-sm font-medium md:col-span-2">Alamat (jalan, nomor, RT/RW) *
            <input v-model="form.address" required maxlength="255" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Kelurahan / desa *
            <input data-isi="huruf" v-model="form.village" placeholder="Contoh: Dago" required maxlength="100" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Kecamatan *
            <input data-isi="huruf" v-model="form.district" placeholder="Contoh: Coblong" required maxlength="100" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Kota / kabupaten *
            <input data-isi="huruf" v-model="form.city" placeholder="Contoh: Bandung" required maxlength="100" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Kode pos *
            <input data-isi="angka" v-model="form.postal_code" placeholder="Contoh: 40135" required inputmode="numeric" pattern="\d{5}" maxlength="5" title="5 angka" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium">Nomor kontak
            <input data-isi="telepon" v-model="form.contact_phone" maxlength="20" inputmode="tel" :class="field" />
        </label>
        <label class="grid gap-1 text-sm font-medium md:col-span-2">Deskripsi
            <textarea v-model="form.description" maxlength="2000" rows="3" class="rounded-md border bg-background p-3" />
        </label>
        <RepeatableList v-model="form.facilities" label="Fasilitas" placeholder="Contoh: Wi-Fi" add-label="Tambah fasilitas" :max-items="30" :max-length="50" />
        <RepeatableList v-model="form.rules" label="Peraturan" placeholder="Contoh: Tamu maksimal jam 22.00" add-label="Tambah peraturan" :max-items="30" :max-length="300" />
        <LocationPicker v-model:latitude="form.latitude" v-model:longitude="form.longitude" class="md:col-span-2" />
    </div>
</template>

