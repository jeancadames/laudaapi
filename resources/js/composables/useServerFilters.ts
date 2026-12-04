import { router } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

/**
 * Filtros de una lista que resuelve el servidor. Cada cambio vuelve a pedir
 * la página 1; la búsqueda espera a que se deje de escribir. «all» y el texto
 * vacío no viajan en la dirección.
 *
 * `query()` devuelve la cadena de consulta actual (con la página), para que el
 * detalle pueda volver a la misma lista.
 */
export function useServerFilters<F extends Record<string, string>>(
    path: string,
    initial: F,
    currentPage: () => number,
    typed: Array<keyof F> = ['search'],
) {
    const filters = reactive({ ...initial }) as F;
    const isLoading = ref(false);

    let unsubscribe: Array<() => void> = [];
    onMounted(() => {
        unsubscribe = [
            router.on('start', () => (isLoading.value = true)),
            router.on('finish', () => (isLoading.value = false)),
        ];
    });
    onBeforeUnmount(() => unsubscribe.forEach((off) => off()));

    function query(page: number = currentPage()): string {
        const params = new URLSearchParams();
        for (const [key, value] of Object.entries(filters)) {
            const text = String(value ?? '').trim();
            if (text && text !== 'all') params.set(key, text);
        }
        if (page > 1) params.set('page', String(page));

        const text = params.toString();

        return text ? `?${text}` : '';
    }

    function apply() {
        router.get(
            `${path}${query(1)}`,
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    let timer: number | null = null;
    watch(
        () => ({ ...filters }),
        (now, before) => {
            const changed = Object.keys(now).filter(
                (key) => now[key] !== before[key],
            );
            if (!changed.length) return;

            if (timer) window.clearTimeout(timer);
            const onlyTyped = changed.every((key) => typed.includes(key));
            timer = window.setTimeout(apply, onlyTyped ? 350 : 0);
        },
    );
    onBeforeUnmount(() => {
        if (timer) window.clearTimeout(timer);
    });

    const hasFilters = computed(() =>
        Object.values(filters).some((value) => {
            const text = String(value ?? '').trim();

            return text !== '' && text !== 'all';
        }),
    );

    function clear() {
        for (const key of Object.keys(filters) as Array<keyof F>) {
            filters[key] = (typed.includes(key) ? '' : 'all') as F[keyof F];
        }
    }

    return { filters, isLoading, query, hasFilters, clear };
}
