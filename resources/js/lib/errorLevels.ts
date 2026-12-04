/**
 * Registro de errores: la gravedad con su nombre y su color, y el tipo de
 * error sin la ruta completa de la clase.
 */
import type { PanelTone } from '@/components/panel/ui';

const LEVELS: Record<string, string> = {
    emergency: 'Emergencia',
    alert: 'Alerta',
    critical: 'Crítico',
    error: 'Error',
    warning: 'Aviso',
    notice: 'Nota',
    info: 'Información',
    debug: 'Depuración',
};

const SERIOUS = ['emergency', 'alert', 'critical', 'error'];

const key = (level: string | null | undefined) =>
    String(level ?? '')
        .toLowerCase()
        .trim();

export const errorLevelLabel = (level: string | null | undefined) =>
    LEVELS[key(level)] ?? (level || 'Sin gravedad');

export const errorLevelTone = (level: string | null | undefined): PanelTone =>
    SERIOUS.includes(key(level))
        ? 'bad'
        : key(level) === 'warning'
          ? 'waiting'
          : 'neutral';

/** `Illuminate\Http\Client\RequestException` → «RequestException». */
export const errorTypeName = (type: string | null | undefined) =>
    String(type ?? '')
        .split('\\')
        .pop()!
        .trim();

/** «https://laudaapi.com/subscriber/services/my?x=1» → «/subscriber/services/my». */
export function errorPath(url: string | null | undefined): string {
    if (!url) return '';
    try {
        return new URL(url, 'https://local.invalid').pathname;
    } catch {
        return url;
    }
}
