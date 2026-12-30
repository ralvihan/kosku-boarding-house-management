import { ref } from 'vue';

export type Tone = 'good' | 'bad' | 'warn' | 'info';
export const toasts = ref<Array<{ id: number; text: string; tone: Tone }>>([]);
let next = 0;

export function notify(text: string, tone: Tone = 'good') {
    if (toasts.value.some((item) => item.text === text)) return;
    toasts.value.push({ id: ++next, text, tone });
}

export function dismiss(id: number) {
    toasts.value = toasts.value.filter((item) => item.id !== id);
}
