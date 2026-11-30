/**
 * Soluciones del sitio público (portada y /servicios).
 *
 * La clave de cada solución identifica su ficha y su ancla en el catálogo.
 * Las claves publicadas están registradas en `config/public_solutions.php`.
 * Las claves de las soluciones principales coinciden con
 * `config/ecosystem_hub.php`.
 */
import {
    Boxes,
    Calculator,
    FileText,
    Landmark,
    MessageCircle,
    ShieldCheck,
    Store,
    TrendingUp,
    Truck,
    Users,
    type LucideIcon,
} from 'lucide-vue-next';

export type SolutionArea = {
    key: string;
    title: string;
    summary: string;
};

export type Solution = {
    key: string;
    name: string;
    area: string;
    summary: string;
    description: string;
    includes: string[];
    connects: string[];
    site: string;
    icon: LucideIcon;
    /** Marca pequeña de color: punto, borde de icono. */
    accent: string;
    accentSoft: string;
};

export type SectorSolution = {
    id: string;
    name: string;
    category: string;
    description: string;
    focus: string;
    site: string;
    icon: LucideIcon;
};

export const solutionAreas: SolutionArea[] = [
    {
        key: 'clientes-y-ventas',
        title: 'Clientes y ventas',
        summary: 'Atrae conversaciones y conviértelas en clientes.',
    },
    {
        key: 'operacion',
        title: 'Operación',
        summary: 'Vende, cobra y despacha desde un solo lugar.',
    },
    {
        key: 'compras',
        title: 'Compras',
        summary: 'Ordena proveedores, compras y recepción.',
    },
    {
        key: 'facturacion-y-cumplimiento',
        title: 'Facturación y cumplimiento',
        summary: 'Factura ante la DGII y lleva tus obligaciones al día.',
    },
];

export const solutions: Solution[] = [
    {
        key: 'social',
        name: 'Social',
        area: 'clientes-y-ventas',
        summary: 'Redes sociales, mensajes y nuevos contactos.',
        description:
            'Publica contenido, responde mensajes desde una sola bandeja y convierte conversaciones en contactos comerciales.',
        includes: [
            'Contenido y publicaciones',
            'Bandeja de mensajes unificada',
            'Captura de interesados',
            'Resultados de tus redes',
        ],
        connects: ['crm'],
        site: 'https://social.laudaapi.com',
        icon: MessageCircle,
        accent: 'bg-pink-500',
        accentSoft: 'bg-pink-50 text-pink-700',
    },
    {
        key: 'crm',
        name: 'CRM',
        area: 'clientes-y-ventas',
        summary: 'Clientes, oportunidades y seguimiento comercial.',
        description:
            'Organiza a tus clientes y oportunidades, y da seguimiento a cada venta hasta cerrarla.',
        includes: [
            'Clientes y contactos',
            'Oportunidades por etapa',
            'Registro de actividades',
            'Seguimiento del equipo comercial',
        ],
        connects: ['social', 'pos'],
        site: 'https://crm.laudaapi.com',
        icon: Users,
        accent: 'bg-blue-500',
        accentSoft: 'bg-blue-50 text-blue-700',
    },
    {
        key: 'pos',
        name: 'POS',
        area: 'operacion',
        summary: 'Ventas, inventario, cobros y despacho.',
        description:
            'Registra ventas, controla el inventario, gestiona crédito y cobros, y organiza rutas y despacho.',
        includes: [
            'Punto de venta',
            'Inventario y almacenes',
            'Crédito y cobros',
            'Rutas y despacho',
        ],
        connects: ['crm', 'ecf'],
        site: 'https://pos.laudaapi.com',
        icon: Store,
        accent: 'bg-emerald-500',
        accentSoft: 'bg-emerald-50 text-emerald-700',
    },
    {
        key: 'bys',
        name: 'BYS',
        area: 'compras',
        summary: 'Compras, proveedores y abastecimiento.',
        description:
            'Gestiona proveedores, solicitudes de compra, importaciones y la recepción de mercancía.',
        includes: [
            'Proveedores',
            'Solicitudes y órdenes de compra',
            'Importaciones',
            'Recepción y abastecimiento',
        ],
        connects: ['ecf', 'cumplimiento'],
        site: 'https://bys.laudaapi.com',
        icon: Boxes,
        accent: 'bg-violet-500',
        accentSoft: 'bg-violet-50 text-violet-700',
    },
    {
        key: 'ecf',
        name: 'e-CF',
        area: 'facturacion-y-cumplimiento',
        summary: 'Facturación electrónica ante la DGII.',
        description:
            'Emite comprobantes fiscales electrónicos, envíalos a la DGII y consulta la respuesta de cada uno.',
        includes: [
            'Firma de comprobantes',
            'Envío a la DGII',
            'Estado y respuesta de cada envío',
            'Certificación como emisor',
        ],
        connects: ['pos', 'bys', 'cumplimiento'],
        site: 'https://ecf.laudaapi.com',
        icon: FileText,
        accent: 'bg-amber-500',
        accentSoft: 'bg-amber-50 text-amber-800',
    },
    {
        key: 'cumplimiento',
        name: 'Cumplimiento',
        area: 'facturacion-y-cumplimiento',
        summary: 'Obligaciones fiscales y vencimientos al día.',
        description:
            'Lleva el calendario de obligaciones, los documentos y el seguimiento fiscal de tu empresa.',
        includes: [
            'Calendario de obligaciones',
            'Documentos fiscales',
            'Control de vencimientos',
            'Seguimiento por período',
        ],
        connects: ['ecf', 'bys'],
        site: 'https://cumplimiento.laudaapi.com',
        icon: ShieldCheck,
        accent: 'bg-teal-500',
        accentSoft: 'bg-teal-50 text-teal-700',
    },
];

/**
 * Soluciones para necesidades o sectores concretos. Se ofrecen bajo
 * solicitud: la acción es pedir información, no abrir un sitio.
 */
export const sectorSolutions: SectorSolution[] = [
    {
        id: 'tesoreria',
        name: 'Tesorería',
        category: 'Finanzas',
        description: 'Pagos, bancos, caja, conciliación y nómina aprobada.',
        focus: 'Pagos + bancos',
        site: 'https://tesoreria.laudaapi.com',
        icon: Landmark,
    },
    {
        id: 'bi',
        name: 'BI',
        category: 'Inteligencia',
        description:
            'Dashboards, métricas, reporting y análisis sobre información conectada y preparada.',
        focus: 'Análisis + decisiones',
        site: 'https://bi.laudaapi.com',
        icon: TrendingUp,
    },
    {
        id: 'rrhh',
        name: 'Recursos humanos',
        category: 'Gestión interna',
        description: 'Empleados, expedientes y procesos de personal.',
        focus: 'Personas',
        site: 'https://rrhh.laudaapi.com',
        icon: Users,
    },
    {
        id: 'proyectos',
        name: 'Proyectos',
        category: 'Gestión interna',
        description: 'Tareas, ejecución, entregables y avance.',
        focus: 'Tareas + avance',
        site: 'https://proyectos.laudaapi.com',
        icon: Boxes,
    },
    {
        id: 'eventos',
        name: 'Eventos',
        category: 'Operación especializada',
        description: 'Eventos, actividades, invitados y operación.',
        focus: 'Eventos',
        site: 'https://eventos.laudaapi.com',
        icon: Calculator,
    },
    {
        id: 'transporte',
        name: 'Transporte de personal',
        category: 'Operación especializada',
        description: 'Rutas, unidades, pasajeros y movilidad interna.',
        focus: 'Rutas + movilidad',
        site: 'https://transporte.laudaapi.com',
        icon: Truck,
    },
    {
        id: 'gruas',
        name: 'Servicios de grúas',
        category: 'Sector',
        description: 'Asignación, asistencia, evidencia y servicios.',
        focus: 'Asistencia',
        site: 'https://gruas.laudaapi.com',
        icon: Truck,
    },
    {
        id: 'prestamos',
        name: 'Préstamos',
        category: 'Sector',
        description: 'Préstamos, cuotas, cartera y cobranza.',
        focus: 'Cartera',
        site: 'https://loans.laudaapi.com',
        icon: Calculator,
    },
    {
        id: 'concesionarios',
        name: 'Concesionarios',
        category: 'Sector',
        description:
            'Inventario de vehículos, ventas, financiamiento y clientes.',
        focus: 'Vehículos + ventas',
        site: 'https://dealers.laudaapi.com',
        icon: Store,
    },
];

/** URL pública de la ficha. */
export function solutionHref(key: string): string {
    return `/servicios/${encodeURIComponent(key)}`;
}

export function solutionByKey(key: string): Solution | undefined {
    return solutions.find((solution) => solution.key === key);
}

export function solutionsInArea(area: string): Solution[] {
    return solutions.filter((solution) => solution.area === area);
}

/** Nombre legible para cualquier clave (principal o de sector). */
export function solutionName(key: string): string {
    return (
        solutionByKey(key)?.name ??
        sectorSolutions.find((item) => item.id === key)?.name ??
        ''
    );
}
