<script setup>
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';

defineProps({
    pesan: { type: String, required: true },
    tombol: { type: String, required: true },
});
const emit = defineEmits(['jawab']);
</script>

<template>
    <Dialog :open="true" @update:open="(buka) => !buka && emit('jawab', false)">
        <DialogContent>
            <DialogTitle>Konfirmasi</DialogTitle>
            <DialogDescription>{{ pesan }}</DialogDescription>
            <DialogFooter>
                <Button type="button" variant="outline" @click="emit('jawab', false)">Batal</Button>
                <Button type="button" variant="destructive" @click="emit('jawab', true)">{{ tombol }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
