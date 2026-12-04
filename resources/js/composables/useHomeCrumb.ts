/**
 * Primera miga de las pantallas que usan los dos paneles (Mi cuenta): el
 * Inicio de quien la abre. Las pantallas de un solo panel escriben su Inicio
 * directamente.
 */
import { usePage } from '@inertiajs/vue3';
import type { BreadcrumbItem } from '@/types';

export function useHomeCrumb(): BreadcrumbItem {
    const user = usePage().props.auth?.user as
        | { role?: string | null }
        | null
        | undefined;

    return {
        title: 'Inicio',
        href: user?.role === 'admin' ? '/dashboard' : '/app',
    };
}
