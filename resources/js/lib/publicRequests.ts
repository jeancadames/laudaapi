/**
 * Apoyo de los formularios públicos (demo, contacto y Diagnóstico LAUDA 360).
 * POST /contact responde JSON: éxito `{ success, message }`, validación 422
 * `{ errors: { campo: [mensaje] } }` y 419 cuando la sesión de seguridad vence.
 */
import { reactive } from 'vue';

export type FieldErrors = Record<string, string>;

function xsrfCookie(): string {
    const prefix = 'XSRF-TOKEN=';
    const item = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith(prefix));

    if (!item) return '';

    const value = item.slice(prefix.length);

    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
}

export function csrfHeaders(): Record<string, string> {
    const xsrf = xsrfCookie();

    if (xsrf) return { 'X-XSRF-TOKEN': xsrf };

    const meta =
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';

    return meta ? { 'X-CSRF-TOKEN': meta } : {};
}

export function jsonHeaders(): Record<string, string> {
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...csrfHeaders(),
    };
}

/** Renueva la cookie de sesión tras un 419. */
export async function refreshCsrf(): Promise<boolean> {
    const response = await fetch('/', {
        headers: { Accept: 'text/html' },
        credentials: 'same-origin',
        cache: 'no-store',
    });

    if (!response.ok) return false;

    const html = await response.text();
    const fresh =
        new DOMParser()
            .parseFromString(html, 'text/html')
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') || '';
    const current = document.querySelector('meta[name="csrf-token"]');

    if (current && fresh) current.setAttribute('content', fresh);

    return Boolean(xsrfCookie() || fresh);
}

/** Convierte `{ 'metadata.company_size': ['…'] }` en `{ company_size: '…' }`. */
export function fieldErrors(raw: unknown): FieldErrors {
    const result: FieldErrors = {};

    if (!raw || typeof raw !== 'object') return result;

    for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
        const message = Array.isArray(value) ? value[0] : value;

        if (typeof message !== 'string') continue;

        result[key.replace(/^metadata\./, '')] = message;
    }

    return result;
}

export const SESSION_EXPIRED =
    'Tu sesión de seguridad venció. Vuelve a enviar el formulario.';
export const GENERIC_FAILURE =
    'No pudimos enviar tu solicitud. Inténtalo de nuevo en unos minutos o escríbenos a contacto@laudaapi.com.';

/** Mueve el foco al primer campo con error. */
export function focusFirstError(form: HTMLElement | null): void {
    const invalid = form?.querySelector<HTMLElement>('[aria-invalid="true"]');

    invalid?.focus();
}

/* ----- Precarga del formulario de contacto ----- */

export type ContactReason = 'demo' | 'consulta';

export const contactPrefill = reactive({
    reason: 'demo' as ContactReason,
    solution: '',
    /** Cambia en cada petición para que el formulario reaccione. */
    nonce: 0,
});

function prefersReducedMotion(): boolean {
    return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}

export function scrollToSection(id: string): void {
    const target = document.getElementById(id);

    if (!target) {
        window.location.assign(`/#${id}`);

        return;
    }

    target.scrollIntoView({
        behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        block: 'start',
    });
    history.replaceState(history.state, '', `#${id}`);
}

/** Lleva al formulario de contacto con el motivo y la solución elegidos. */
export function requestContact(reason: ContactReason, solution = ''): void {
    contactPrefill.reason = reason;
    contactPrefill.solution = solution;
    contactPrefill.nonce += 1;
    scrollToSection('contacto');
}
