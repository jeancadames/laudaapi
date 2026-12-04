/**
 * Solicitudes de activación: cómo se nombra cada estado y cómo se lee el
 * enlace de activación que el servidor guarda en `metadata`.
 */
import type { PanelTone } from '@/components/panel/ui';

export type ActivationStatus =
    | 'pending'
    | 'accepted'
    | 'trialing'
    | 'expired'
    | 'converted'
    | 'discarded';

export const ACTIVATION_STATUSES: ActivationStatus[] = [
    'pending',
    'accepted',
    'trialing',
    'expired',
    'converted',
    'discarded',
];

/** Una solicitud. */
const ONE: Record<ActivationStatus, string> = {
    pending: 'Pendiente',
    accepted: 'Aceptada',
    trialing: 'En prueba',
    expired: 'Vencida',
    converted: 'Cliente',
    discarded: 'Descartada',
};

/** El grupo, para los filtros. */
const MANY: Record<ActivationStatus, string> = {
    pending: 'Pendientes',
    accepted: 'Aceptadas',
    trialing: 'En prueba',
    expired: 'Vencidas',
    converted: 'Clientes',
    discarded: 'Descartadas',
};

const TONES: Record<ActivationStatus, PanelTone> = {
    pending: 'waiting',
    accepted: 'info',
    trialing: 'info',
    expired: 'neutral',
    converted: 'good',
    discarded: 'neutral',
};

/** Qué significa cada estado, en una frase, para el detalle. */
const MEANING: Record<ActivationStatus, string> = {
    pending: 'Se le envió el enlace de activación y aún no lo ha usado.',
    accepted:
        'Usó el enlace de activación. Aún no ha empezado su periodo de prueba.',
    trialing: 'Está en su periodo de prueba.',
    expired:
        'Venció antes de completarse: se acabó el plazo del enlace o el del periodo de prueba.',
    converted: 'Pasó a ser cliente.',
    discarded: 'La solicitud se descartó.',
};

export const activationLabel = (status: ActivationStatus | null | undefined) =>
    status ? (ONE[status] ?? status) : '—';

export const activationGroupLabel = (status: ActivationStatus) =>
    MANY[status] ?? status;

export const activationTone = (
    status: ActivationStatus | null | undefined,
): PanelTone => (status ? (TONES[status] ?? 'neutral') : 'neutral');

export const activationMeaning = (
    status: ActivationStatus | null | undefined,
) => (status ? (MEANING[status] ?? '') : '');

type Meta = Record<string, unknown> | null | undefined;

const text = (meta: Meta, key: string): string | null => {
    const value = meta?.[key];

    return typeof value === 'string' && value ? value : null;
};

/** El correo con el enlace de activación: cuándo salió, cuándo vence y cuántas veces se envió. */
export function activationLink(meta: Meta) {
    const sentAt = text(meta, 'activation_email_sent_at');
    const expiresAt = text(meta, 'activation_email_expires_at');
    const count = meta?.activation_email_send_count;
    const time = expiresAt ? new Date(expiresAt).getTime() : Number.NaN;

    return {
        sentAt,
        expiresAt,
        sendCount: typeof count === 'number' ? count : 0,
        expired: !Number.isNaN(time) && time < Date.now(),
    };
}
