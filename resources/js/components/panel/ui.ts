/**
 * Botones de los paneles. Zona de toque de 44 px y letra de 15 px: se leen y
 * se aciertan sin esfuerzo. Rojo solo para la acción principal de la
 * pantalla; negro para abrir o avanzar; blanco con borde para lo secundario.
 */
const base =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-[15px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-50';

export const panelButton = {
    primary: `${base} bg-red-600 text-white hover:bg-red-700 focus-visible:outline-red-600`,
    dark: `${base} bg-slate-950 text-white hover:bg-slate-800 focus-visible:outline-slate-950 dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200`,
    secondary: `${base} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:outline-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:hover:bg-slate-900`,
} as const;

/** Tarjeta blanca que agrupa una lista o un bloque. */
export const panelCard =
    'overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)] dark:border-slate-800 dark:bg-slate-950';

export type PanelTone = 'good' | 'waiting' | 'bad' | 'info' | 'neutral';
