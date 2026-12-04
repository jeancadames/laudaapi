/**
 * Botones del portal del cliente. Son los mismos de los paneles
 * (`components/panel/ui.ts`): 44 px de alto y letra de 15 px. Rojo solo para
 * la acción principal; negro para abrir o avanzar; blanco para lo secundario.
 */
import { panelButton } from '@/components/panel/ui';

export const portalButton = {
    ...panelButton,
    link: 'inline-flex min-h-11 items-center gap-1 text-[15px] font-semibold text-slate-700 underline-offset-4 hover:text-slate-950 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 disabled:cursor-not-allowed disabled:opacity-50 dark:text-slate-300 dark:hover:text-white',
} as const;
