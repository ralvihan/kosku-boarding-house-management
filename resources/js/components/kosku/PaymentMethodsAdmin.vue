<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Flash from '@/components/kosku/Flash.vue';
import PaymentLogo from '@/components/kosku/PaymentLogo.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sessionApi as api } from '@/services/sessionApi';

export type Method = { code: string; name: string; kind: string; account_number: string; account_name: string; is_active: boolean; logo: string | null };

defineProps<{ methods: Method[] }>();

const form = ref<Method | null>(null);
const saving = ref(false);
const error = ref('');
const message = ref('');

const numberLabel = (method: Method) => (method.kind === 'bank' ? 'Nomor rekening' : 'Nomor HP e-wallet');

async function save(method: Method, success: string) {
    error.value = '';
    message.value = '';
    saving.value = true;
    try {
        await api.put(`/admin/payment-methods/${method.code}`, {
            account_number: method.account_number,
            account_name: method.account_name,
            is_active: method.is_active,
        });
        form.value = null;
        message.value = success;
        router.reload({ only: ['methods'] });
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Metode pembayaran gagal disimpan.';
    } finally {
        saving.value = false;
    }
}

async function uploadLogo(event: Event, method: Method) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    const data = new FormData();
    data.append('logo', file);
    error.value = '';
    saving.value = true;
    try {
        await api.upload(`/admin/payment-methods/${method.code}/logo`, data);
        form.value = null;
        message.value = `Logo ${method.name} disimpan.`;
        router.reload({ only: ['methods'] });
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Logo gagal diunggah.';
    } finally {
        input.value = '';
        saving.value = false;
    }
}

function toggle(method: Method) {
    if (!method.account_number || !method.account_name) {
        form.value = { ...method, is_active: true };
        return;
    }
    void save({ ...method, is_active: !method.is_active }, `${method.name} ${method.is_active ? 'dinonaktifkan' : 'diaktifkan'}.`);
}
</script>

<template>
    <section class="space-y-4 rounded-xl border bg-card p-5">
        <div>
            <h2 class="text-lg font-semibold">Metode pembayaran</h2>
            <p class="text-sm text-muted-foreground">Hanya metode aktif yang bisa dipilih pemilik kos. Nonaktifkan jika sedang gangguan.</p>
        </div>
        <Flash v-model="error" tone="bad" />
        <Flash v-model="message" />
        <p v-if="!methods.some((m) => m.is_active)" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm">
            Belum ada metode aktif, jadi pemilik kos tidak bisa mengajukan promosi.
        </p>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <article v-for="method in methods" :key="method.code" class="space-y-3 rounded-xl border p-4">
                <div class="flex items-center gap-3">
                    <PaymentLogo :src="method.logo" :name="method.name" />
                    <h3 class="min-w-0 flex-1 font-semibold">{{ method.name }}</h3>
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="method.is_active"
                        :aria-label="`Aktifkan ${method.name}`"
                        :disabled="saving"
                        class="relative h-6 w-11 shrink-0 rounded-full transition disabled:opacity-50"
                        :class="method.is_active ? 'bg-primary' : 'bg-muted-foreground/30'"
                        @click="toggle(method)"
                    >
                        <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white transition" :class="{ 'translate-x-5': method.is_active }" />
                    </button>
                </div>
                <div class="text-sm">
                    <p class="font-medium break-all">{{ method.account_number || 'Nomor belum diisi' }}</p>
                    <p class="text-muted-foreground">{{ method.account_name || 'Nama pemilik belum diisi' }}</p>
                </div>
                <Button variant="outline" size="sm" class="w-full" @click="form = { ...method }">Ubah</Button>
            </article>
        </div>

        <Dialog :open="form !== null" @update:open="(open: boolean) => { if (!open) form = null }">
            <DialogContent v-if="form">
                <DialogHeader>
                    <DialogTitle>Ubah {{ form.name }}</DialogTitle>
                    <DialogDescription>Periksa nomor dengan teliti karena dipakai pemilik kos untuk transfer.</DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="save({ ...form }, `${form.name} disimpan.`)">
                    <div class="grid gap-2">
                        <Label for="account-number">{{ numberLabel(form) }} *</Label>
                        <Input id="account-number" v-model="form.account_number" inputmode="numeric" pattern="[0-9]{5,30}" maxlength="30" required placeholder="Angka saja" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="account-name">Atas nama *</Label>
                        <Input id="account-name" v-model="form.account_name" maxlength="100" required placeholder="Nama pemilik akun" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="account-logo">Logo (PNG, maks. 1 MB)</Label>
                        <input id="account-logo" type="file" accept="image/png" :disabled="saving" @change="uploadLogo($event, form)" />
                        <p class="text-xs text-muted-foreground">Logo langsung tersimpan begitu dipilih.</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_active" type="checkbox" />
                        Aktif
                    </label>
                    <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="form = null">Batal</Button>
                        <Button type="submit" :disabled="saving">{{ saving ? 'Menyimpan...' : 'Simpan' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
