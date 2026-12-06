/**
 * Estado y acción de una aplicación del portal (Inicio y Panel de control).
 *
 * Contrato C14 (EcosystemHubService): el servidor resuelve por rol y vínculo
 * `connection_state` y `connection_action`:
 * - `open`            → abrir con `launch_url`.
 * - `connect_account` → la persona vincula o confirma su cuenta (`connect_url`).
 * - `connect_company` → quien administra vincula la empresa (`connect_url`).
 * - `ask_admin`       → un miembro no puede vincular la empresa: pide ayuda;
 *                       `connect_url` solo muestra el estado en Conexiones.
 * Sin `connection_action` (contrato anterior), se deduce de las URL.
 */
export type ConnectionAction =
    | 'open'
    | 'connect_account'
    | 'connect_company'
    | 'ask_admin';

export type PortalAppLike = {
    title: string;
    launch_url: string | null;
    connect_url?: string | null;
    connection_action?: ConnectionAction | null;
};

export type PortalAppAction = {
    kind: ConnectionAction;
    status: string;
    tone: 'active' | 'pending' | 'neutral';
    label: string;
    href: string | null;
    /** Rojo solo cuando quien mira puede completar la conexión. */
    emphasis: 'dark' | 'primary' | 'secondary';
};

/** Acción del servidor o, con el contrato anterior, deducida de las URL. */
export function connectionAction(
    app: PortalAppLike,
    isTenantAdmin: boolean,
): ConnectionAction {
    if (app.connection_action) return app.connection_action;

    const url = app.launch_url ?? '';
    const legacyConnect =
        !!app.connect_url ||
        (url.startsWith('/business/identity') && !url.includes('/launch'));

    if (!legacyConnect) return 'open';

    return isTenantAdmin ? 'connect_company' : 'ask_admin';
}

export function needsConnection(
    app: PortalAppLike,
    isTenantAdmin = false,
): boolean {
    return connectionAction(app, isTenantAdmin) !== 'open';
}

export function portalAppAction(
    app: PortalAppLike,
    isTenantAdmin: boolean,
): PortalAppAction {
    const connect = app.connect_url ?? app.launch_url ?? null;

    switch (connectionAction(app, isTenantAdmin)) {
        case 'connect_account':
            return {
                kind: 'connect_account',
                status: 'Conecta tu cuenta',
                tone: 'pending',
                label: 'Conectar mi cuenta',
                href: connect,
                emphasis: 'primary',
            };
        case 'connect_company':
            return {
                kind: 'connect_company',
                status: 'Por conectar',
                tone: 'pending',
                label: `Conectar ${app.title}`,
                href: connect,
                emphasis: 'primary',
            };
        case 'ask_admin':
            return {
                kind: 'ask_admin',
                status: 'Pendiente de la empresa',
                tone: 'neutral',
                label: 'Ver estado',
                href: connect,
                emphasis: 'secondary',
            };
        default:
            return {
                kind: 'open',
                status: 'Activa',
                tone: 'active',
                label: `Abrir ${app.title}`,
                href: app.launch_url,
                emphasis: 'dark',
            };
    }
}

/**
 * Una sola nota sobre la cuadrícula: una línea por cada tipo de pendiente
 * presente, nunca repetida en cada tarjeta.
 */
export function connectionNotes(
    apps: PortalAppLike[],
    isTenantAdmin: boolean,
): string[] {
    const kinds = new Set(
        apps.map((app) => connectionAction(app, isTenantAdmin)),
    );
    const notes: string[] = [];

    if (kinds.has('connect_account')) {
        notes.push(
            '«Conecta tu cuenta»: la aplicación ya está conectada con tu empresa; falta vincular tu usuario. Toma un minuto.',
        );
    }

    if (kinds.has('connect_company')) {
        notes.push(
            '«Por conectar»: conéctala una vez con tu empresa y quedará lista para tu equipo.',
        );
    }

    if (kinds.has('ask_admin')) {
        notes.push(
            '«Pendiente de la empresa»: quien administra la cuenta debe conectarla primero. Pídeselo; después podrás conectar tu cuenta.',
        );
    }

    return notes;
}

export const SUPPORT_PATH = '/app/soporte';
