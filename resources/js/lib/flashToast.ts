import { router } from '@inertiajs/vue3';
import { notify } from '@/lib/toast';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const data = (event as CustomEvent).detail?.flash?.toast as FlashToast | undefined;
        if (!data) return;
        notify(data.message, data.type === 'error' ? 'bad' : data.type === 'warning' ? 'warn' : 'good');
    });
}
