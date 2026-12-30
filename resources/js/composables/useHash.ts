import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

export function useHash() {
    const hash = ref(window.location.hash.slice(1));
    const update = () => {
        hash.value = window.location.hash.slice(1);
    };

    window.addEventListener('hashchange', update);
    const offNavigate = router.on('navigate', update);
    const offFinish = router.on('finish', update);

    onMounted(update);
    onBeforeUnmount(() => {
        window.removeEventListener('hashchange', update);
        offNavigate();
        offFinish();
    });

    return hash;
}
