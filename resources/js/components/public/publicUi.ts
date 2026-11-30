/**
 * Estilos del sitio público (portada, /servicios). Mismo lenguaje que el
 * portal (components/portal/buttons.ts): rojo para la acción principal,
 * negro para entrar, blanco con borde para lo secundario.
 */
const base =
    'inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60';

export const publicButton = {
    primary: `${base} min-h-11 px-5 text-sm bg-red-600 text-white hover:bg-red-700 focus-visible:outline-red-600`,
    dark: `${base} min-h-11 px-5 text-sm bg-slate-950 text-white hover:bg-slate-800 focus-visible:outline-slate-950`,
    secondary: `${base} min-h-11 px-5 text-sm border border-slate-300 bg-white text-slate-900 hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-slate-500`,
    large: 'min-h-12 px-6 text-base',
    link: 'inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-slate-900 underline-offset-4 hover:text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500',
} as const;

export const field = {
    label: 'mb-1.5 block text-sm font-medium text-slate-800',
    required: 'text-red-600',
    input: 'block w-full min-h-11 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 placeholder:text-slate-400 transition-colors focus:border-slate-900 focus:outline-2 focus:outline-offset-0 focus:outline-slate-900/15 aria-[invalid=true]:border-red-500 sm:text-sm',
    error: 'mt-1.5 text-sm text-red-700',
    hint: 'mt-1.5 text-sm text-slate-600',
} as const;

export const surface = {
    page: 'bg-[#F7F7F5] text-slate-950',
    card: 'rounded-2xl border border-slate-200 bg-white',
    container: 'mx-auto w-full max-w-6xl px-4 sm:px-6',
    eyebrow: 'text-sm font-semibold text-red-700',
    h2: 'text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl',
    lead: 'text-base leading-relaxed text-slate-600',
} as const;
