/**
 * País, moneda y zona horaria por su nombre. Lo que se guarda no cambia de
 * formato («DO», «DOP», «America/Santo_Domingo»); aquí solo se nombra, para
 * que nadie tenga que escribir ni leer códigos.
 */
import { timezoneLabel } from '@/lib/timezoneLabel';

export type Choice = readonly [value: string, label: string];

export const COUNTRY_CHOICES: readonly Choice[] = [
    ['DO', 'República Dominicana'],
    ['PR', 'Puerto Rico'],
    ['US', 'Estados Unidos'],
    ['PA', 'Panamá'],
    ['CO', 'Colombia'],
    ['MX', 'México'],
    ['ES', 'España'],
];

export const CURRENCY_CHOICES: readonly Choice[] = [
    ['DOP', 'Peso dominicano'],
    ['USD', 'Dólar'],
    ['EUR', 'Euro'],
];

export const TIMEZONE_CHOICES: readonly Choice[] = [
    ['America/Santo_Domingo', 'República Dominicana'],
    ['America/Puerto_Rico', 'Puerto Rico'],
    ['America/New_York', 'EE. UU., costa este (Miami)'],
    ['America/Chicago', 'EE. UU., centro (Chicago)'],
    ['America/Los_Angeles', 'EE. UU., costa oeste'],
    ['America/Panama', 'Panamá'],
    ['America/Bogota', 'Colombia (Bogotá)'],
    ['America/Mexico_City', 'México (Ciudad de México)'],
    ['Europe/Madrid', 'España (Madrid)'],
];

const known = (choices: readonly Choice[], value: string) =>
    choices.find(([code]) => code === value)?.[1];

/** «DO» → «República Dominicana». Un código desconocido se muestra tal cual. */
export function countryName(code: string | null | undefined): string {
    const value = String(code ?? '')
        .trim()
        .toUpperCase();
    if (!value) return '';

    const name = known(COUNTRY_CHOICES, value);
    if (name) return name;

    try {
        return (
            new Intl.DisplayNames(['es'], { type: 'region' }).of(value) ?? value
        );
    } catch {
        return value;
    }
}

/** «DOP» → «Peso dominicano». Un código desconocido se muestra tal cual. */
export function currencyName(code: string | null | undefined): string {
    const value = String(code ?? '')
        .trim()
        .toUpperCase();
    if (!value) return '';

    const name = known(CURRENCY_CHOICES, value);
    if (name) return name;

    try {
        const found = new Intl.DisplayNames(['es'], { type: 'currency' }).of(
            value,
        );

        return found && found !== value
            ? found.charAt(0).toUpperCase() + found.slice(1)
            : value;
    } catch {
        return value;
    }
}

/** «America/Santo_Domingo» → «República Dominicana»; fuera de la lista, «Otra zona (hora de …)». */
export function timezoneName(timezone: string | null | undefined): string {
    const value = String(timezone ?? '').trim();
    if (!value) return '';

    return (
        known(TIMEZONE_CHOICES, value) ?? `Otra zona (${timezoneLabel(value)})`
    );
}

/**
 * Las opciones de una lista más el valor guardado cuando no está en ella:
 * así un dato fuera de la lista se conserva en lugar de perderse al guardar.
 */
export function withSaved(
    choices: readonly Choice[],
    saved: string | null | undefined,
    name: (value: string) => string,
): readonly Choice[] {
    const value = String(saved ?? '').trim();

    return !value || choices.some(([code]) => code === value)
        ? choices
        : [...choices, [value, name(value) || value]];
}
