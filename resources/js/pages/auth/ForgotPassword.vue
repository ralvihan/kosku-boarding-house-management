<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Lupa password',
        description:
            'Masukkan email akun kamu untuk menerima link reset password',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Lupa password" />

    <div
        v-if="status"
        class="mb-5 rounded-xl bg-[var(--good-bg)] px-4 py-3 text-center text-sm font-medium text-[var(--good)]"
    >
        Jika email tersebut terdaftar, link reset password sudah kami kirim.
    </div>

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="email"
                    required
                    v-focus
                    placeholder="nama@email.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="mt-5">
                <Button
                    size="lg"
                    class="w-full"
                    :disabled="processing"
                    data-test="email-password-reset-link-button"
                >
                    <Spinner v-if="processing" />
                    Kirim link reset
                </Button>
            </div>
        </Form>

        <div class="text-center text-sm text-muted-foreground">
            Sudah ingat?
            <TextLink :href="login()">Masuk</TextLink>
        </div>
    </div>
</template>
