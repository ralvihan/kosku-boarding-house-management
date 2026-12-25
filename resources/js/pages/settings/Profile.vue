<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import { sessionApi } from '@/services/sessionApi.js';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const userInitials = computed(() =>
    user.value.name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase(),
);
const cropSource = ref('');
const cropImage = ref<HTMLImageElement | null>(null);
const zoom = ref(1);
const cropOffset = reactive({ x: 0, y: 0 });
const dragOrigin = ref<{
    x: number;
    y: number;
    offsetX: number;
    offsetY: number;
} | null>(null);
const avatarError = ref('');
const avatarMessage = ref('');
const avatarSaving = ref(false);
const cropSize = 240;
const maxAvatarSize = 2 * 1024 * 1024;

const imageScale = computed(() => {
    if (!cropImage.value) return 1;
    return Math.max(
        cropSize / cropImage.value.naturalWidth,
        cropSize / cropImage.value.naturalHeight,
    );
});
const cropImageStyle = computed(() => {
    if (!cropImage.value) return {};
    return {
        width: `${cropImage.value.naturalWidth * imageScale.value}px`,
        height: `${cropImage.value.naturalHeight * imageScale.value}px`,
        left: `calc(50% + ${cropOffset.x}px)`,
        top: `calc(50% + ${cropOffset.y}px)`,
        transform: `translate(-50%, -50%) scale(${zoom.value})`,
    };
});

function choosePhoto(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    avatarError.value = '';
    avatarMessage.value = '';
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        avatarError.value = 'Format foto harus JPG, PNG, atau WEBP.';
        return;
    }
    if (file.size > maxAvatarSize) {
        avatarError.value = 'Ukuran foto maksimal 2 MB.';
        return;
    }

    const source = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
        if (cropSource.value) URL.revokeObjectURL(cropSource.value);
        cropSource.value = source;
        cropImage.value = image;
        zoom.value = 1;
        cropOffset.x = 0;
        cropOffset.y = 0;
    };
    image.onerror = () => {
        URL.revokeObjectURL(source);
        avatarError.value = 'Foto tidak bisa dibuka. Coba pilih gambar lain.';
    };
    image.src = source;
}

function clampCropOffset() {
    if (!cropImage.value) return;
    const width = cropImage.value.naturalWidth * imageScale.value * zoom.value;
    const height =
        cropImage.value.naturalHeight * imageScale.value * zoom.value;
    cropOffset.x = Math.max(
        -Math.max(0, (width - cropSize) / 2),
        Math.min(Math.max(0, (width - cropSize) / 2), cropOffset.x),
    );
    cropOffset.y = Math.max(
        -Math.max(0, (height - cropSize) / 2),
        Math.min(Math.max(0, (height - cropSize) / 2), cropOffset.y),
    );
}

function startCropDrag(event: PointerEvent) {
    if (!cropImage.value) return;
    dragOrigin.value = {
        x: event.clientX,
        y: event.clientY,
        offsetX: cropOffset.x,
        offsetY: cropOffset.y,
    };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}

function moveCrop(event: PointerEvent) {
    if (!dragOrigin.value) return;
    cropOffset.x =
        dragOrigin.value.offsetX + event.clientX - dragOrigin.value.x;
    cropOffset.y =
        dragOrigin.value.offsetY + event.clientY - dragOrigin.value.y;
    clampCropOffset();
}

function stopCropDrag() {
    dragOrigin.value = null;
}

function changeZoom(event: Event) {
    zoom.value = Number((event.target as HTMLInputElement).value);
    clampCropOffset();
}

function canvasBlob(canvas: HTMLCanvasElement, quality: number) {
    return new Promise<Blob>((resolve, reject) => {
        canvas.toBlob(
            (blob) => {
                if (blob) resolve(blob);
                else reject(new Error('Potongan foto gagal diproses.'));
            },
            'image/jpeg',
            quality,
        );
    });
}

async function savePhoto() {
    if (!cropImage.value) return;
    avatarError.value = '';
    avatarMessage.value = '';
    avatarSaving.value = true;

    try {
        const canvas = document.createElement('canvas');
        canvas.width = 512;
        canvas.height = 512;
        const context = canvas.getContext('2d');
        if (!context) throw new Error('Browser tidak bisa memproses foto.');

        const scale = imageScale.value * zoom.value;
        const drawnWidth = cropImage.value.naturalWidth * scale;
        const drawnHeight = cropImage.value.naturalHeight * scale;
        const outputScale = canvas.width / cropSize;
        const left = (cropSize - drawnWidth) / 2 + cropOffset.x;
        const top = (cropSize - drawnHeight) / 2 + cropOffset.y;
        context.drawImage(
            cropImage.value,
            left * outputScale,
            top * outputScale,
            drawnWidth * outputScale,
            drawnHeight * outputScale,
        );

        let blob = await canvasBlob(canvas, 0.9);
        if (blob.size > maxAvatarSize) blob = await canvasBlob(canvas, 0.75);
        if (blob.size > maxAvatarSize) {
            throw new Error('Hasil foto masih lebih dari 2 MB.');
        }

        const form = new FormData();
        form.append(
            'photo',
            new File([blob], 'profil.jpg', { type: 'image/jpeg' }),
        );
        await sessionApi.upload('/me/avatar', form);
        if (cropSource.value) URL.revokeObjectURL(cropSource.value);
        cropSource.value = '';
        cropImage.value = null;
        avatarMessage.value = 'Foto profil berhasil diperbarui.';
        router.reload({ only: ['auth'] });
    } catch (error) {
        avatarError.value =
            error instanceof Error
                ? error.message
                : 'Foto profil gagal diperbarui.';
    } finally {
        avatarSaving.value = false;
    }
}

onBeforeUnmount(() => {
    if (cropSource.value) URL.revokeObjectURL(cropSource.value);
});
</script>

<template>
    <Head title="Pengaturan profil" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profil & pengaturan"
            description="Perbarui informasi dan foto yang tampil di akunmu."
        />

        <section class="space-y-4 rounded-xl border p-6">
            <div class="flex items-center gap-4">
                <div
                    class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-full bg-muted text-xl font-semibold"
                >
                    <img
                        v-if="user.avatar_url"
                        :src="user.avatar_url"
                        :alt="`Foto profil ${user.name}`"
                        class="size-full object-cover"
                    />
                    <span v-else>{{ userInitials }}</span>
                </div>
                <div class="space-y-1">
                    <p class="font-medium">Foto profil</p>
                    <p class="text-sm text-muted-foreground">
                        JPG, PNG, atau WEBP · maksimal 2 MB
                    </p>
                    <label
                        class="inline-flex cursor-pointer items-center rounded-md border px-3 py-2 text-sm font-medium hover:bg-muted"
                    >
                        Pilih foto
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            :disabled="avatarSaving"
                            @change="choosePhoto"
                        />
                    </label>
                </div>
            </div>

            <p v-if="avatarError" role="alert" class="text-sm text-destructive">
                {{ avatarError }}
            </p>
            <p
                v-if="avatarMessage"
                role="status"
                class="text-sm text-green-600"
            >
                {{ avatarMessage }}
            </p>

            <div
                v-if="cropImage"
                class="grid justify-items-center gap-3 border-t pt-4"
            >
                <div
                    class="relative aspect-square w-60 touch-none overflow-hidden rounded-full bg-muted"
                    aria-label="Geser foto untuk mengatur potongan"
                    @pointerdown="startCropDrag"
                    @pointermove="moveCrop"
                    @pointerup="stopCropDrag"
                    @pointercancel="stopCropDrag"
                >
                    <img
                        :src="cropSource"
                        :style="cropImageStyle"
                        alt=""
                        draggable="false"
                        class="pointer-events-none absolute max-w-none select-none"
                    />
                    <span
                        class="pointer-events-none absolute inset-0 rounded-full border-2 border-white/90"
                    />
                </div>
                <p class="text-center text-sm text-muted-foreground">
                    Geser foto untuk mengatur posisinya.
                </p>
                <label class="w-full max-w-xs text-sm">
                    Perbesar foto
                    <input
                        :value="zoom"
                        type="range"
                        min="1"
                        max="3"
                        step="0.01"
                        class="mt-2 w-full accent-primary"
                        @input="changeZoom"
                    />
                </label>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="
                            zoom = 1;
                            cropOffset.x = 0;
                            cropOffset.y = 0;
                        "
                    >
                        Atur ulang
                    </Button>
                    <Button
                        type="button"
                        :disabled="avatarSaving"
                        @click="savePhoto"
                    >
                        {{ avatarSaving ? 'Menyimpan...' : 'Simpan foto' }}
                    </Button>
                </div>
            </div>
        </section>

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nama</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Nama lengkap"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    readonly
                    placeholder="Email"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="phone">Nomor telepon</Label>
                <Input
                    id="phone"
                    class="mt-1 block w-full"
                    name="phone"
                    :default-value="user.phone ?? ''"
                    maxlength="20"
                    autocomplete="tel"
                    inputmode="tel"
                    placeholder="Opsional"
                />
                <InputError class="mt-2" :message="errors.phone" />
            </div>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Simpan perubahan</Button
                >
            </div>
        </Form>
    </div>
</template>
