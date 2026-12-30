<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Camera, ImagePlus, Pencil } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { sessionApi } from '@/services/sessionApi.js';

const props = defineProps<{
    role: string;
    verified: boolean;
    address: string | null;
    joinedAt: string | null;
}>();

type Kind = 'avatar' | 'cover';

const page = usePage();
const user = computed<any>(() => page.props.auth.user);
const editing = ref(false);
const saving = ref(false);
const photoError = ref('');
const files = ref<Partial<Record<Kind, File>>>({});
const previews = ref<Partial<Record<Kind, string>>>({});
const form = useForm({ name: '', email: '', phone: '' });

const fields = [
    { key: 'name', label: 'Nama', type: 'text', required: true, placeholder: 'Nama lengkap' },
    { key: 'email', label: 'Email', type: 'email', required: true, placeholder: 'nama@email.com' },
    { key: 'phone', label: 'Nomor HP', type: 'tel', required: false, placeholder: '08xxxxxxxxxx' },
] as const;

const readonlyFields = computed(() => [
    { label: 'Peran', value: props.role },
    { label: 'Alamat kos', value: props.address },
    { label: 'Bergabung sejak', value: props.joinedAt },
].filter((item) => item.value));

const avatar = computed(() => previews.value.avatar ?? user.value.avatar_url);
const cover = computed(() => previews.value.cover ?? user.value.cover_url);

function clearFiles() {
    Object.values(previews.value).forEach((url) => URL.revokeObjectURL(url));
    previews.value = {};
    files.value = {};
    photoError.value = '';
}

function start() {
    clearFiles();
    form.clearErrors();
    form.name = user.value.name;
    form.email = user.value.email;
    form.phone = user.value.phone ?? '';
    editing.value = true;
}

function cancel() {
    clearFiles();
    editing.value = false;
}

function pick(kind: Kind, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) return;

    if (file.size > 2 * 1024 * 1024) {
        photoError.value = 'Ukuran gambar maksimal 2 MB.';
        return;
    }

    photoError.value = '';
    if (previews.value[kind]) URL.revokeObjectURL(previews.value[kind]!);
    files.value[kind] = file;
    previews.value[kind] = URL.createObjectURL(file);
}

async function uploadFiles() {
    try {
        for (const kind of Object.keys(files.value) as Kind[]) {
            const data = new FormData();
            data.append('photo', files.value[kind]!);
            await sessionApi.upload(`/me/${kind}`, data);
            delete files.value[kind];
        }
        cancel();
        router.reload();
    } catch (error) {
        photoError.value = error instanceof Error ? error.message : 'Gambar gagal diunggah.';
    } finally {
        saving.value = false;
    }
}

function save() {
    saving.value = true;
    form.patch('/settings/profile', {
        preserveScroll: true,
        onSuccess: () => void uploadFiles(),
        onError: () => (saving.value = false),
    });
}

onBeforeUnmount(clearFiles);
</script>

<template>
    <Head title="Profil" />

    <form class="overflow-hidden rounded-3xl border bg-card" @submit.prevent="save">
        <div class="profile-aurora relative h-60">
            <img v-if="cover" data-foto-sendiri :src="cover" alt="Sampul profil" class="size-full object-cover" />
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-card to-transparent"></div>
            <label v-if="editing" class="absolute right-4 bottom-4 flex cursor-pointer items-center gap-2 rounded-full border bg-card px-4 py-2 text-sm font-semibold active:scale-[0.98]">
                <ImagePlus class="size-4" />
                Ganti sampul
                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick('cover', $event)" />
            </label>
        </div>

        <div class="p-6">
            <div class="relative flex flex-wrap items-end justify-between gap-3">
                <div class="relative -mt-20 size-28">
                    <div class="flex size-full items-center justify-center overflow-hidden rounded-full border-4 border-card bg-[#d9623b] text-4xl font-semibold text-white">
                        <img v-if="avatar" data-foto-sendiri :src="avatar" :alt="user.name" class="size-full object-cover" />
                        <span v-else>{{ user.name.charAt(0) }}</span>
                    </div>
                    <label v-if="editing" class="absolute right-0 bottom-0 cursor-pointer rounded-full border bg-card p-2 text-foreground shadow-sm hover:bg-muted active:scale-[0.98]" title="Ganti foto">
                        <Camera class="size-4" />
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" aria-label="Ganti foto" @change="pick('avatar', $event)" />
                    </label>
                </div>

                <div class="ml-auto flex gap-2">
                    <template v-if="editing">
                        <Button type="button" variant="outline" class="rounded-full" :disabled="saving" @click="cancel">Batal</Button>
                        <Button type="submit" class="rounded-full" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan' }}</Button>
                    </template>
                    <Button v-else type="button" class="rounded-full" @click.prevent="start">
                        <Pencil class="size-4" />
                        Edit profil
                    </Button>
                </div>
            </div>
            <InputError :message="photoError" />

            <h2 class="mt-3 flex items-center gap-2 text-2xl font-semibold">
                {{ user.name }}
                <BadgeCheck v-if="verified" class="size-7 fill-[#1d9bf0] text-white" aria-label="Terverifikasi" />
            </h2>
            <span class="mt-1 inline-block rounded-full bg-[#d9623b] px-3 py-1 text-xs font-semibold text-white">{{ role }}</span>

            <section
                v-for="section in [
                    { title: 'Informasi pribadi', keys: ['name'] },
                    { title: 'Kontak', keys: ['email', 'phone'] },
                ]"
                :key="section.title"
                class="mt-6 border-t pt-6"
            >
                <h3 class="mb-4 text-sm font-semibold text-muted-foreground">{{ section.title }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="field in fields.filter((f) => section.keys.includes(f.key))" :key="field.key">
                        <label :for="field.key" class="text-sm text-muted-foreground">{{ field.label }}</label>
                        <input
                            v-if="editing"
                            :id="field.key"
                            :data-isi="field.key === 'name' ? 'huruf' : field.key === 'phone' ? 'telepon' : undefined"
                            v-model="form[field.key]"
                            :type="field.type"
                            :required="field.required"
                            :placeholder="field.placeholder"
                            class="mt-1 h-11 w-full rounded-xl border bg-background px-3"
                        />
                        <p v-else class="font-medium break-words">{{ user[field.key] || '-' }}</p>
                        <InputError :message="form.errors[field.key]" />
                    </div>
                </div>
            </section>

            <section class="mt-6 border-t pt-6">
                <h3 class="mb-4 text-sm font-semibold text-muted-foreground">Informasi akun</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="item in readonlyFields" :key="item.label">
                        <p class="text-sm text-muted-foreground">{{ item.label }}</p>
                        <p :class="editing ? 'mt-1 flex min-h-11 items-center rounded-xl border bg-card px-3 py-2 text-muted-foreground' : 'font-medium'">
                            {{ item.value }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </form>
</template>


