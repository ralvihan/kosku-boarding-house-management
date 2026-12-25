<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verifikasi email',
        description:
            'Klik link verifikasi yang sudah kami kirim ke email kamu.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Verifikasi email" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-5 rounded-xl bg-[var(--good-bg)] px-4 py-3 text-center text-sm font-medium text-[var(--good)]"
    >
        Link verifikasi baru sudah dikirim ke email kamu.
    </div>

    <Form
        v-bind="send.form()"
        class="flex flex-col gap-5 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" size="lg" class="w-full">
            <Spinner v-if="processing" />
            Kirim ulang email
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            Keluar
        </TextLink>
    </Form>
</template>
