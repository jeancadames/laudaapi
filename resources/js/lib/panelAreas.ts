/**
 * Áreas del menú de los paneles (superadmin y portal del cliente).
 *
 * El menú lateral muestra pocas entradas —las áreas— y cada área reparte sus
 * páginas en pestañas dentro de la pantalla. Qué páginas ve cada persona lo
 * sigue decidiendo `AppSidebar.vue` (rol, permisos y funciones activas): aquí
 * solo se agrupan las que ya le llegaron. Una página nueva que todavía no
 * tenga área aparece en «Más», nunca se pierde.
 */
import {
    Banknote,
    Boxes,
    Building2,
    CircleUser,
    Compass,
    Ellipsis,
    House,
    Inbox,
    LayoutGrid,
    LifeBuoy,
    Package,
    Plug,
    ReceiptText,
    Settings2,
    Tags,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import type { NavItem } from '@/types';

export type PanelLane = 'admin' | 'tenant_admin' | 'tenant_user';

export type PanelTab = {
    title: string;
    href: string;
};

export type PanelArea = {
    key: string;
    title: string;
    /** Nombre corto para la barra inferior del móvil. */
    short: string;
    icon: Component;
    href: string;
    tabs: PanelTab[];
    /** Las cuatro primeras con esta marca van en la barra inferior del móvil. */
    primary: boolean;
    /** Va al pie del menú (Ayuda). */
    footer: boolean;
    /** No es una entrada del menú: se abre desde el nombre de la persona. */
    hidden?: boolean;
    /** Prefijos que también pertenecen al área aunque no sean una pestaña. */
    match: string[];
};

/**
 * «Mi cuenta» es igual en los dos paneles. No ocupa una entrada del menú
 * (se abre desde el nombre de la persona), pero sus páginas llevan las
 * mismas pestañas que cualquier otra área.
 */
const ACCOUNT_AREA: PanelArea = {
    key: 'cuenta',
    title: 'Mi cuenta',
    short: 'Cuenta',
    icon: CircleUser,
    href: '/settings/profile',
    tabs: [
        { title: 'Mis datos', href: '/settings/profile' },
        { title: 'Contraseña', href: '/settings/password' },
        { title: 'Verificación en dos pasos', href: '/settings/two-factor' },
        { title: 'Apariencia', href: '/settings/appearance' },
    ],
    primary: false,
    footer: false,
    hidden: true,
    match: [],
};

type AreaDefinition = {
    key: string;
    title: string;
    short?: string;
    icon: Component;
    /** Páginas del área, en el orden de sus pestañas. */
    hrefs?: string[];
    /** Nombre de la pestaña cuando conviene uno más corto que el del menú. */
    labels?: Record<string, string>;
    /** Área formada por una sección completa del menú (p. ej. «Servicios»). */
    section?: string;
    primary?: boolean;
    footer?: boolean;
    match?: string[];
};

/** Solo coinciden con su ruta exacta: el resto de rutas empieza igual. */
const EXACT_ONLY = ['/app', '/dashboard'];

const DEFINITIONS: Record<PanelLane, AreaDefinition[]> = {
    admin: [
        {
            key: 'inicio',
            title: 'Inicio',
            icon: House,
            hrefs: ['/dashboard'],
            primary: true,
        },
        {
            key: 'clientes',
            title: 'Clientes',
            icon: Building2,
            hrefs: [
                '/admin/company',
                '/admin/subscribers',
                '/admin/subscriptions',
            ],
            labels: { '/admin/company': 'Empresas' },
            primary: true,
        },
        {
            key: 'cobros',
            title: 'Cobros',
            icon: Banknote,
            hrefs: ['/admin/payments', '/admin/invoices'],
            match: ['/admin/business-transfer-proofs'],
            primary: true,
        },
        {
            key: 'solicitudes',
            title: 'Solicitudes',
            icon: Inbox,
            hrefs: ['/admin/requests', '/admin/contacts'],
            labels: {
                '/admin/requests': 'De activación',
                '/admin/contacts': 'De contacto',
            },
            match: ['/admin/activations'],
            primary: true,
        },
        {
            key: 'lauda360',
            title: 'LAUDA 360',
            short: '360',
            icon: Compass,
            hrefs: [
                '/admin/diagnosis-requests',
                '/admin/transformation-360/implementation-requests',
                '/admin/transformation-360',
                '/admin/transformation-360/data-bi',
                '/admin/branding-evaluations',
            ],
            labels: {
                '/admin/diagnosis-requests': 'Diagnósticos',
                '/admin/transformation-360/implementation-requests':
                    'Implementación',
                '/admin/transformation-360': 'Transformación',
                '/admin/transformation-360/data-bi': 'Datos y BI',
                '/admin/branding-evaluations': 'Branding',
            },
        },
        {
            key: 'catalogo',
            title: 'Catálogo',
            icon: Tags,
            hrefs: [
                '/admin/business-catalog',
                '/admin/business-implementations',
            ],
            labels: {
                '/admin/business-catalog': 'Tarifas',
                '/admin/business-implementations': 'Implementaciones',
            },
        },
        {
            key: 'servicios',
            title: 'Servicios',
            icon: Boxes,
            section: 'Servicios',
            match: ['/admin/services'],
        },
        {
            key: 'sistema',
            title: 'Sistema',
            icon: Settings2,
            hrefs: ['/admin/auditlog', '/admin/errorlog'],
            labels: { '/admin/errorlog': 'Errores' },
        },
    ],
    tenant_admin: [
        {
            key: 'inicio',
            title: 'Inicio',
            icon: House,
            hrefs: ['/app'],
            match: ['/erp'],
            primary: true,
        },
        {
            key: 'aplicaciones',
            title: 'Aplicaciones',
            short: 'Apps',
            icon: LayoutGrid,
            hrefs: ['/app/control', '/business/identity'],
            labels: {
                '/app/control': 'Mis aplicaciones',
                '/business/identity': 'Conexiones',
            },
            match: ['/subscriber/apps'],
        },
        {
            key: 'paquete',
            title: 'Mi paquete',
            short: 'Paquete',
            icon: Package,
            hrefs: [
                '/subscriber/subscription',
                '/subscriber/services/my',
                '/subscriber/usage',
                '/app/business/self-service',
                '/app/business/quotes',
            ],
            labels: {
                '/subscriber/subscription': 'Suscripción',
                '/subscriber/services/my': 'Servicios',
            },
            match: ['/subscriber/services', '/subscriber/activation'],
            primary: true,
        },
        {
            key: 'pagos',
            title: 'Pagos',
            icon: ReceiptText,
            hrefs: [
                '/subscriber/invoices',
                '/subscriber/payments',
                '/subscriber/payment-methods',
            ],
            primary: true,
        },
        {
            key: 'empresa',
            title: 'Mi empresa',
            short: 'Empresa',
            icon: Building2,
            hrefs: [
                '/subscriber/company',
                '/subscriber/users',
                '/subscriber/security',
            ],
            labels: { '/subscriber/company': 'Datos' },
            primary: true,
        },
        {
            key: 'lauda360',
            title: 'LAUDA 360',
            short: '360',
            icon: Compass,
            hrefs: [
                '/app/diagnostico-360',
                '/app/transformacion-360',
                '/app/branding-identidad',
                '/app/transformacion-360/datos-bi',
            ],
            labels: {
                '/app/diagnostico-360': 'Diagnóstico',
                '/app/transformacion-360': 'Transformación',
                '/app/branding-identidad': 'Branding',
                '/app/transformacion-360/datos-bi': 'Datos y BI',
            },
            match: ['/diagnostico'],
        },
    ],
    tenant_user: [
        {
            key: 'inicio',
            title: 'Inicio',
            icon: House,
            hrefs: ['/app'],
            match: ['/erp'],
            primary: true,
        },
        {
            key: 'conexiones',
            title: 'Conexiones',
            icon: Plug,
            hrefs: ['/business/identity'],
            primary: true,
        },
    ],
};

const SUPPORT_MATCH = ['/app/soporte', '/subscriber/support', '/erp/support'];

export type FlatSection = { title?: string; items: NavItem[] };

const hrefOf = (item: NavItem): string => String(item.href);

/**
 * Agrupa en áreas las páginas que `AppSidebar` ya resolvió para la persona.
 * `footerItems` son las entradas del pie (hoy, Soporte): forman el área
 * «Ayuda».
 */
export function buildPanelAreas(
    lane: PanelLane,
    sections: FlatSection[],
    footerItems: NavItem[] = [],
): PanelArea[] {
    const available = new Map<string, NavItem>();
    for (const section of sections) {
        for (const item of section.items) {
            if (!available.has(hrefOf(item))) {
                available.set(hrefOf(item), item);
            }
        }
    }

    const claimed = new Set<string>();
    const areas: PanelArea[] = [];

    for (const definition of DEFINITIONS[lane]) {
        const members = definition.section
            ? (sections.find((s) => s.title === definition.section)?.items ??
              [])
            : (definition.hrefs ?? [])
                  .map((href) => available.get(href))
                  .filter((item): item is NavItem => Boolean(item));

        if (!members.length) continue;

        members.forEach((item) => claimed.add(hrefOf(item)));
        areas.push({
            key: definition.key,
            title: definition.title,
            short: definition.short ?? definition.title,
            icon: definition.icon,
            href: hrefOf(members[0]),
            tabs: members.map((item) => ({
                title: definition.labels?.[hrefOf(item)] ?? item.title,
                href: hrefOf(item),
            })),
            primary: Boolean(definition.primary),
            footer: Boolean(definition.footer),
            match: definition.match ?? [],
        });
    }

    const rest = [...available.values()].filter(
        (item) => !claimed.has(hrefOf(item)),
    );
    if (rest.length) {
        areas.push({
            key: 'mas',
            title: 'Más',
            short: 'Más',
            icon: Ellipsis,
            href: hrefOf(rest[0]),
            tabs: rest.map((item) => ({
                title: item.title,
                href: hrefOf(item),
            })),
            primary: false,
            footer: false,
            match: [],
        });
    }

    if (footerItems.length) {
        areas.push({
            key: 'ayuda',
            title: 'Ayuda',
            short: 'Ayuda',
            icon: LifeBuoy,
            href: hrefOf(footerItems[0]),
            tabs: footerItems.map((item) => ({
                title: item.title,
                href: hrefOf(item),
            })),
            // Quien solo usa aplicaciones necesita la ayuda a mano.
            primary: lane === 'tenant_user',
            footer: true,
            match: SUPPORT_MATCH,
        });
    }

    areas.push(ACCOUNT_AREA);

    return areas;
}

/** Cuánto coincide una ruta con una página: 0 si no pertenece a ella. */
function matchLength(path: string, href: string): number {
    if (path === href) return href.length + 1;
    if (EXACT_ONLY.includes(href)) return 0;

    return path.startsWith(`${href}/`) ? href.length : 0;
}

export type PanelLocation = {
    area: PanelArea | null;
    /** Pestaña abierta; `null` en una pantalla del área que no es pestaña. */
    tab: PanelTab | null;
};

/** Área y pestaña de la ruta actual: gana la coincidencia más larga. */
export function locatePanel(areas: PanelArea[], path: string): PanelLocation {
    let best: PanelLocation = { area: null, tab: null };
    let bestLength = 0;

    for (const area of areas) {
        for (const tab of area.tabs) {
            const length = matchLength(path, tab.href);
            if (length > bestLength) {
                best = { area, tab };
                bestLength = length;
            }
        }
        for (const prefix of area.match) {
            const length = matchLength(path, prefix);
            if (length > bestLength) {
                best = { area, tab: null };
                bestLength = length;
            }
        }
    }

    return best;
}
