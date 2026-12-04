<script setup lang="ts">
/**
 * Catálogo y tarifas (administración).
 *
 * La pantalla se lee antes de editarse: «Resumen» muestra la lista de precios
 * de la versión y cada sección presenta sus elementos como fichas; los campos
 * aparecen al pulsar «Editar». Los datos, las reglas y las llamadas al
 * servidor son los de siempre: aquí solo cambia cómo se presentan.
 */
import { Head, router } from '@inertiajs/vue3';
import {
    Check,
    CircleAlert,
    ExternalLink,
    Plus,
    Tags,
    Trash2,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import OfferPriceGrid from '@/components/admin/OfferPriceGrid.vue';
import BusinessAmountInput from '@/components/BusinessAmountInput.vue';
import BusinessCapacitySummary from '@/components/BusinessCapacitySummary.vue';
import BusinessTransitionSummary from '@/components/BusinessTransitionSummary.vue';
import EditCard from '@/components/panel/EditCard.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { jsonHeaders } from '@/lib/publicRequests';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import type {
    BusinessCatalog,
    CatalogVersion,
    CapacityDimension,
    CapacityPolicy,
    ProductCode,
    QuoteResult,
    QuoteSelection,
} from '@/types/businessCatalog';

type Company = { id: number; name: string; active: boolean };
type SavedQuote = {
    id: number;
    public_id: string;
    company_id: number;
    issued_at: string;
    valid_until: string;
};
const props = defineProps<{
    installed: boolean;
    initialCapacityPolicy: CapacityPolicy;
    versions: CatalogVersion[];
    selected: CatalogVersion | null;
    currentId: number | null;
    services: {
        id: number;
        title: string;
        service_key: string;
        active: boolean;
    }[];
    audit: {
        id: number;
        event: string;
        created_at: string;
        user: { name: string } | null;
        data: { before: unknown; after: unknown };
    }[];
    quotes: SavedQuote[];
}>();
const base = '/admin/business-catalog';
const payload = ref<BusinessCatalog | null>(null);
const busy = ref(false);
const errors = ref<string[]>([]);
const notice = ref('');
const section = ref<SectionKey>('summary');
const effectiveAt = ref('');
const result = ref<QuoteResult | null>(null);
const quoteId = ref<string | null>(null);
const transitionTarget = ref<number | null>(null);
const transitionConfirmed = ref(false);
const transitionReady = computed(
    () =>
        !result.value?.transition_requires_review ||
        (result.value.transition_review?.eligible &&
            transitionTarget.value !== null &&
            transitionConfirmed.value),
);
watch(result, () => {
    transitionTarget.value = null;
    transitionConfirmed.value = false;
});
watch([transitionTarget, transitionConfirmed], () => {
    idempotencyKey.value = '';
});
const companySearch = ref('');
const companies = ref<Company[]>([]);
const companyId = ref<number | null>(null);
const newCode = ref('');
const idempotencyKey = ref('');
const selection = ref<QuoteSelection>({
    offer: 'business',
    level: 'initial',
    cycle: 'monthly',
    implementation: 'guided',
    addons: {},
    discount: null,
});
const dimensions: { code: CapacityDimension; name: string }[] = [
    { code: 'documents', name: 'Documentos / mes' },
    { code: 'branches', name: 'Sucursales' },
    { code: 'registers', name: 'Cajas POS' },
    { code: 'users', name: 'Usuarios' },
];
const sections = {
    summary: 'Resumen',
    products: 'Productos',
    capacities: 'Capacidad',
    offers: 'Ofertas y paquetes',
    addons: 'Adicionales',
    implementations: 'Implementación',
    discounts: 'Descuentos',
    general: 'Condiciones',
    quote: 'Cotizador',
    history: 'Historial',
};
type SectionKey = keyof typeof sections;

/** El menú de secciones, en el orden en que se arma una lista de precios. */
const sectionGroups: { title: string | null; keys: SectionKey[] }[] = [
    { title: null, keys: ['summary'] },
    {
        title: 'Lo que se vende',
        keys: ['products', 'capacities', 'offers', 'addons', 'implementations'],
    },
    { title: 'Reglas', keys: ['discounts', 'general'] },
    { title: 'Herramientas', keys: ['quote', 'history'] },
];
const sectionHelp: Record<SectionKey, string> = {
    summary: 'La lista de precios de esta versión, de un vistazo.',
    products:
        'Las aplicaciones que se pueden vender y lo que incluye cada una.',
    capacities:
        'Cuánto incluye cada nivel y cómo se cuentan los usuarios, las cajas y las sucursales.',
    offers: 'Cada producto o paquete con su precio por nivel.',
    addons: 'Lo que se puede sumar a una oferta: más documentos, usuarios, cajas u horas.',
    implementations:
        'Las formas de poner en marcha al cliente y lo que cuesta cada una.',
    discounts:
        'Promociones y condiciones particulares. Se aplica una por cotización.',
    general:
        'Impuesto, descuento anual, validez de las cotizaciones y publicación de esta versión.',
    quote: 'Calcula una cotización y, si quieres, emítela para una empresa.',
    history: 'Quién cambió qué en esta versión y las cotizaciones emitidas.',
};
/** Secciones donde se pueden agregar elementos, con el texto de su botón. */
const addLabels: Partial<Record<SectionKey, string>> = {
    offers: 'Agregar oferta',
    capacities: 'Agregar nivel',
    addons: 'Agregar adicional',
    implementations: 'Agregar modalidad',
    discounts: 'Agregar descuento',
};
const adding = ref(false);
watch(section, () => {
    adding.value = false;
    newCode.value = '';
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Catálogo y tarifas', href: base },
];

/**
 * Las listas vacías llegan como `[]`. Se convierten en objeto para poder
 * agregarles el primer elemento: en una lista, una clave con nombre no se
 * dibuja ni se guarda.
 */
function normalize(catalog: BusinessCatalog | null): BusinessCatalog | null {
    if (!catalog) return null;
    const copy = JSON.parse(JSON.stringify(catalog)) as BusinessCatalog;
    function asMap<T>(value: T): T {
        return (Array.isArray(value) ? { ...value } : value) as T;
    }
    copy.products = asMap(copy.products);
    copy.offers = asMap(copy.offers);
    copy.capacities = asMap(copy.capacities);
    copy.addons = asMap(copy.addons);
    copy.implementations = asMap(copy.implementations);
    copy.discounts = asMap(copy.discounts);
    Object.values(copy.addons).forEach((addon) => {
        addon.capacity = asMap(addon.capacity);
    });
    Object.values(copy.offers).forEach((offer) => {
        offer.levels = asMap(offer.levels);
    });

    return copy;
}
const saved = computed(() => normalize(props.selected?.payload ?? null));

const editable = computed(() => props.selected?.status === 'draft');
const dirty = computed(
    () => JSON.stringify(payload.value) !== JSON.stringify(saved.value),
);

/** Fichas abiertas para editar: «sección:código». */
const openCards = ref(new Set<string>());
function toggleCard(key: string) {
    const next = new Set(openCards.value);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    openCards.value = next;
}
const isOpen = (key: string) => editable.value && openCards.value.has(key);
const statusName = (status: string) =>
    ({ draft: 'Borrador', published: 'Publicado', retired: 'Retirado' })[
        status
    ] ?? status;
const money = (cents: number) =>
    new Intl.NumberFormat('es-DO', {
        style: 'currency',
        currency: 'DOP',
    }).format(cents / 100);
watch(
    () => props.selected,
    (version) => {
        payload.value = normalize(version?.payload ?? null);
        openCards.value = new Set();
        result.value = null;
        quoteId.value = null;
        idempotencyKey.value = '';
    },
    { immediate: true },
);
watch(
    [selection, companyId],
    () => {
        result.value = null;
        quoteId.value = null;
        idempotencyKey.value = '';
    },
    { deep: true },
);

async function request(
    path: string,
    method = 'POST',
    data?: unknown,
): Promise<unknown | null> {
    busy.value = true;
    errors.value = [];
    notice.value = '';
    try {
        const response = await fetch(base + path, {
            method,
            headers: jsonHeaders(),
            credentials: 'same-origin',
            body: data === undefined ? undefined : JSON.stringify(data),
        });
        if (response.status === 419) {
            errors.value = [
                'La sesión cambió. Si tienes cambios sin guardar, cópialos antes de recargar la página y volver a intentarlo.',
            ];
            return null;
        }
        if (!response.headers.get('content-type')?.includes('application/json'))
            throw new Error(
                'No se recibió una respuesta válida. Verifica tu sesión y vuelve a intentar.',
            );
        const body = await response.json();
        if (!response.ok) {
            errors.value = body.errors
                ? (Object.values(body.errors).flat() as string[])
                : [body.message ?? 'No se pudo completar la acción.'];
            return null;
        }
        return body;
    } catch (error) {
        errors.value = [
            error instanceof Error
                ? error.message
                : 'Error de comunicación. Tus entradas se conservan.',
        ];
        return null;
    } finally {
        busy.value = false;
    }
}
function initializeCapacityPolicy() {
    if (payload.value && editable.value) {
        payload.value.capacity_policy = JSON.parse(
            JSON.stringify(props.initialCapacityPolicy),
        );
    }
}
async function initialize() {
    if (await request('/initialize')) router.reload();
}
async function action(kind: 'save' | 'revise' | 'publish' | 'retire') {
    if (!props.selected) return;
    const data: Record<string, unknown> = {
        lock_version: props.selected.lock_version,
    };
    if (kind === 'save') data.payload = payload.value;
    if (kind === 'publish')
        data.effective_at = effectiveAt.value
            ? new Date(effectiveAt.value).toISOString().replace('.000Z', 'Z')
            : null;
    const response = (await request(
        `/${props.selected.id}${kind === 'save' ? '' : '/' + kind}`,
        kind === 'save' ? 'PUT' : 'POST',
        data,
    )) as CatalogVersion | null;
    if (response) {
        notice.value = {
            save: 'Borrador guardado.',
            revise: 'Nueva revisión creada.',
            publish: 'Publicación registrada.',
            retire: 'Versión retirada de nuevas cotizaciones.',
        }[kind];
        router.get(
            base,
            { version: response.id },
            { preserveState: true, preserveScroll: true },
        );
    }
}
async function preview() {
    if (!props.selected) return;
    result.value = (await request(`/${props.selected.id}/preview`, 'POST', {
        selection: selection.value,
        company_id: companyId.value,
    })) as QuoteResult | null;
}
async function issue() {
    if (!props.selected || !result.value || !transitionReady.value) return;
    idempotencyKey.value ||= crypto.randomUUID();
    const response = (await request(`/${props.selected.id}/issue`, 'POST', {
        selection: selection.value,
        company_id: companyId.value,
        lock_version: props.selected.lock_version,
        idempotency_key: idempotencyKey.value,
        transition:
            result.value.transition_requires_review &&
            result.value.transition_review?.eligible
                ? {
                      mode: 'after_paid_periods',
                      target_subscription_id: transitionTarget.value,
                      source_hash: result.value.transition_review.source_hash,
                      confirmed: transitionConfirmed.value,
                  }
                : null,
    })) as { public_id: string } | null;
    if (response) {
        quoteId.value = response.public_id;
        notice.value =
            'Cotización emitida. Conserva sus condiciones durante su vigencia.';
    }
}
async function searchCompanies() {
    const response = await request(
        '/companies?search=' + encodeURIComponent(companySearch.value),
        'GET',
    );
    if (response) companies.value = response as Company[];
}
function addEntry() {
    if (!payload.value) return;
    const code = newCode.value.trim();
    if (!/^[a-z][a-z0-9_-]{0,49}$/.test(code)) {
        errors.value = ['Usa un código en minúsculas, sin espacios.'];
        return;
    }
    const catalog = payload.value;
    const group = section.value;
    if (
        ![
            'offers',
            'capacities',
            'addons',
            'implementations',
            'discounts',
        ].includes(group)
    )
        return;
    if (code in (catalog[group as keyof BusinessCatalog] as object)) {
        errors.value = ['Este código ya existe.'];
        return;
    }
    if (group === 'offers')
        catalog.offers[code] = {
            name: 'Nuevo paquete',
            available: false,
            products: [],
            pricing_method: 'own',
            package_discount_bps: 0,
            levels: Object.fromEntries(
                Object.keys(catalog.capacities).map((key) => [
                    key,
                    { enabled: false, monthly_cents: null, annual_cents: null },
                ]),
            ),
        };
    if (group === 'capacities') {
        catalog.capacities[code] = {
            name: 'Nuevo nivel',
            documents: 1,
            branches: 1,
            registers: 1,
            users: 1,
        };
        Object.values(catalog.offers).forEach((offer) => {
            offer.levels[code] = {
                enabled: false,
                monthly_cents: null,
                annual_cents: null,
            };
        });
    }
    if (group === 'addons')
        catalog.addons[code] = {
            name: 'Nuevo adicional',
            unit: 'unidad',
            block_size: 1,
            price_cents: null,
            recurring: false,
            product: null,
            capacity: {},
        };
    if (group === 'implementations')
        catalog.implementations[code] = {
            name: 'Nueva modalidad',
            price_cents: null,
            hours: 0,
            scope: '',
            offers: [],
        };
    if (group === 'discounts')
        catalog.discounts[code] = {
            name: 'Nueva condición',
            percent_bps: 0,
            company_id: null,
            reason: '',
            compatible_annual: false,
            compatible_package: false,
            offers: [],
            starts_at: '',
            ends_at: '',
        };
    newCode.value = '';
    adding.value = false;
    toggleCard(`${group}:${code}`);
}
function switchMethod(code: string) {
    const offer = payload.value?.offers[code];
    if (!offer) return;
    if (offer.pricing_method === 'sum')
        Object.values(offer.levels).forEach((price) => {
            price.monthly_cents = null;
        });
    else offer.package_discount_bps = 0;
}
function nullableInteger(event: Event): number | null {
    const value = (event.target as HTMLInputElement).value;
    return value === '' ? null : Number(value);
}
function features(event: Event): string[] {
    return (event.target as HTMLTextAreaElement).value
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);
}
function setDiscountDate(
    code: string,
    key: 'starts_at' | 'ends_at',
    event: Event,
) {
    const value = (event.target as HTMLInputElement).value;
    if (payload.value)
        payload.value.discounts[code][key] = value
            ? new Date(value).toISOString().replace('.000Z', 'Z')
            : '';
}
function localDate(value: string) {
    if (!value) return '';
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 16);
}
const dateTime = (value: string | null | undefined) =>
    value
        ? new Intl.DateTimeFormat('es-DO', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value))
        : '';
/** Las tasas se guardan en puntos básicos: 1000 = 10 %. */
const percent = (bps: number) =>
    `${(bps / 100).toLocaleString('es-DO', { maximumFractionDigits: 2 })} %`;
const priceText = (cents: number | null) =>
    cents === null ? 'Precio pendiente' : money(cents);
const count = (n: number, one: string, many: string) =>
    `${n} ${n === 1 ? one : many}`;
const plural = (word: string) =>
    /[aeiouáéíóú]$/i.test(word) ? `${word}s` : `${word}es`;
/** «por caja» o «por cada 500 documentos». */
const perBlock = (addon: { unit: string; block_size: number }) =>
    addon.block_size === 1
        ? `por ${addon.unit}`
        : `por cada ${addon.block_size.toLocaleString('es-DO')} ${plural(addon.unit)}`;
const productName = (code: string) =>
    payload.value?.products[code as ProductCode]?.name ?? code;
const offerName = (code: string) => payload.value?.offers[code]?.name ?? code;
const serviceTitle = (id: number | null) =>
    props.services.find((service) => service.id === id)?.title ?? null;
const sectionCount = (key: SectionKey): number | null => {
    const catalog = payload.value;
    if (!catalog) return null;
    if (
        key === 'products' ||
        key === 'offers' ||
        key === 'capacities' ||
        key === 'addons' ||
        key === 'implementations' ||
        key === 'discounts'
    )
        return Object.keys(catalog[key]).length;

    return null;
};

const isCurrent = computed(
    () => !!props.selected && props.selected.id === props.currentId,
);
/** El estado de la versión, dicho en una frase. */
const versionState = computed<{
    tone: PanelTone;
    label: string;
    text: string;
} | null>(() => {
    const version = props.selected;
    if (!version) return null;
    if (version.status === 'draft')
        return {
            tone: 'waiting',
            label: 'Borrador',
            text: 'Estás editando un borrador. Nada cambia para las cotizaciones nuevas hasta que lo publiques.',
        };
    if (version.status === 'retired')
        return {
            tone: 'neutral',
            label: 'Retirada',
            text: 'Esta versión ya no se usa en cotizaciones nuevas.',
        };
    if (isCurrent.value)
        return {
            tone: 'good',
            label: 'Vigente',
            text: 'Es la versión que se usa hoy en las cotizaciones nuevas. Para cambiar algo, crea una nueva revisión: se abre un borrador con estos mismos datos.',
        };
    if (
        version.effective_at &&
        new Date(version.effective_at).getTime() > Date.now()
    )
        return {
            tone: 'info',
            label: 'Programada',
            text: `Ya está publicada y empieza a regir el ${dateTime(version.effective_at)}.`,
        };

    return {
        tone: 'neutral',
        label: 'Publicada',
        text: 'Está publicada, pero no es la versión vigente.',
    };
});

/**
 * Lo que falta en el borrador para poder publicarlo. Sigue las reglas de
 * publicación del servidor (BusinessCatalogRules); el servidor decide.
 */
const checklist = computed(() => {
    const catalog = payload.value;
    if (!catalog || !editable.value) return [];
    const items: {
        key: string;
        title: string;
        text: string;
        section: SectionKey;
    }[] = [];

    const pendingPrices = Object.values(catalog.offers)
        .filter((offer) => offer.available && offer.pricing_method === 'own')
        .reduce(
            (total, offer) =>
                total +
                Object.values(offer.levels).filter(
                    (level) => level.enabled && level.monthly_cents === null,
                ).length,
            0,
        );
    if (pendingPrices)
        items.push({
            key: 'prices',
            title: count(
                pendingPrices,
                'precio pendiente',
                'precios pendientes',
            ),
            text: 'Hay niveles activos sin precio mensual. Ponles precio o desactívalos.',
            section: 'offers',
        });

    const unlinked = Object.values(catalog.products).filter(
        (product) => product && product.available && !product.service_id,
    ).length;
    if (unlinked)
        items.push({
            key: 'services',
            title: count(
                unlinked,
                'producto sin servicio vinculado',
                'productos sin servicio vinculado',
            ),
            text: 'Están marcados como «Pendiente de vincular».',
            section: 'products',
        });

    const addonsWithoutPrice = Object.values(catalog.addons).filter(
        (addon) => addon.price_cents === null,
    ).length;
    if (addonsWithoutPrice)
        items.push({
            key: 'addons',
            title: count(
                addonsWithoutPrice,
                'adicional sin precio',
                'adicionales sin precio',
            ),
            text: 'Cada adicional necesita su precio por bloque.',
            section: 'addons',
        });

    const incompleteModes = Object.values(catalog.implementations).filter(
        (mode) => mode.price_cents === null || !mode.scope.trim(),
    ).length;
    if (incompleteModes)
        items.push({
            key: 'implementations',
            title: count(
                incompleteModes,
                'modalidad de implementación incompleta',
                'modalidades de implementación incompletas',
            ),
            text: 'Cada modalidad necesita su precio y su alcance.',
            section: 'implementations',
        });

    if (!catalog.capacity_policy)
        items.push({
            key: 'policy',
            title: 'Faltan las reglas de capacidad',
            text: 'Define cómo se cuentan los usuarios, las cajas y las sucursales.',
            section: 'capacities',
        });

    if (catalog.tax_rate === null)
        items.push({
            key: 'tax',
            title: 'Falta la tasa de impuesto',
            text: 'Escribe el porcentaje, aunque sea cero.',
            section: 'general',
        });

    if (catalog.quote_valid_days === null)
        items.push({
            key: 'validity',
            title: 'Falta la validez de las cotizaciones',
            text: 'Indica cuántos días se respeta el precio de una cotización.',
            section: 'general',
        });

    if (!catalog.terms.trim())
        items.push({
            key: 'terms',
            title: 'Faltan las condiciones comerciales',
            text: 'Es el texto que acompaña a cada cotización.',
            section: 'general',
        });

    return items;
});

function go(key: SectionKey) {
    section.value = key;
    window.scrollTo({ top: 0 });
}

/** Un error o un aviso se muestra arriba: se lleva la vista hasta él. */
const messages = ref<HTMLElement | null>(null);
watch([errors, notice], async ([nextErrors, nextNotice]) => {
    if (!nextErrors.length && !nextNotice) return;
    await nextTick();
    messages.value?.scrollIntoView({ block: 'center' });
});

const errorPlaces: Record<string, string> = {
    currency: 'Moneda',
    timezone: 'Zona horaria',
    annual_discount_bps: 'Descuento anual',
    terms: 'Condiciones comerciales',
    quote_valid_days: 'Validez de cotización',
    tax_rate: 'Tasa de impuesto',
    capacity_policy: 'Reglas de capacidad',
    products: 'Productos',
    offers: 'Ofertas y paquetes',
    capacities: 'Capacidad',
    addons: 'Adicionales',
    implementations: 'Implementación',
    discounts: 'Descuentos',
};
const errorFields: Record<string, string> = {
    name: 'Nombre',
    starts_at: 'Empieza',
    ends_at: 'Termina',
    reason: 'Motivo y condiciones',
    percent_bps: 'Descuento (%)',
    company_id: 'Número de empresa',
    offers: 'Ofertas',
    products: 'Productos incluidos',
    pricing_method: 'Método de precio',
    package_discount_bps: 'Descuento de paquete',
    monthly_cents: 'Mensual',
    annual_cents: 'Anual',
    price_cents: 'Precio',
    hours: 'Horas incluidas',
    scope: 'Alcance incluido',
    unit: 'Unidad',
    block_size: 'Tamaño del bloque',
    capacity: 'Capacidad que suma',
    service_id: 'Servicio que se activa',
    description: 'Descripción',
    features: 'Funcionalidades incluidas',
    documents: 'Documentos / mes',
    branches: 'Sucursales',
    registers: 'Cajas POS',
    users: 'Usuarios',
};
/**
 * El servidor responde «descuentos.codigo.campo: mensaje». Se muestra dónde
 * está el problema con los nombres de la pantalla; el mensaje se conserva,
 * salvo los tres genéricos, que se dicen en corto.
 */
function friendlyError(raw: string): string {
    const match = raw.match(/^([a-z_]+(?:\.[a-z0-9_-]+)*): ([\s\S]*)$/);
    if (!match) return raw;
    const [, path, message] = match;
    const parts = path.split('.');
    if (!(parts[0] in errorPlaces)) return raw;

    const where = [errorPlaces[parts[0]]];
    let field: string | undefined;
    if (parts.length > 1) {
        const group = (payload.value as Record<string, unknown> | null)?.[
            parts[0]
        ] as Record<string, { name?: string }> | undefined;
        where.push(group?.[parts[1]]?.name || parts[1]);
        if (parts[2] === 'levels' && parts[3]) {
            where.push(
                `nivel ${payload.value?.capacities[parts[3]]?.name ?? parts[3]}`,
            );
            field = parts[4];
        } else {
            field = parts[2];
        }
    }
    if (field) where.push(errorFields[field] ?? field);

    let text = message;
    if (/^Fecha ISO 8601/.test(message)) text = 'Falta la fecha.';
    else if (/^Texto requerido/.test(message)) text = 'Falta este texto.';
    else if (/^Se requiere un entero/.test(message))
        text = field?.endsWith('_cents')
            ? 'Falta el precio.'
            : 'Falta un número válido.';

    return `${where.join(' › ')}: ${text}`;
}

const eventName = (event: string) =>
    ({
        'business.catalog.initialized': 'Creó el catálogo inicial',
        'business.catalog.revised': 'Creó esta revisión',
        'business.catalog.saved': 'Guardó cambios',
        'business.catalog.published': 'Publicó la versión',
        'business.catalog.retired': 'Retiró la versión',
        'business.quote.issued': 'Emitió una cotización',
    })[event] ?? event;

function changes(
    before: unknown,
    after: unknown,
    path = '',
): { path: string; before: string; after: string }[] {
    if (JSON.stringify(before) === JSON.stringify(after)) return [];
    if (
        before &&
        after &&
        typeof before === 'object' &&
        typeof after === 'object' &&
        !Array.isArray(before) &&
        !Array.isArray(after)
    ) {
        const a = before as Record<string, unknown>,
            b = after as Record<string, unknown>;
        return [...new Set([...Object.keys(a), ...Object.keys(b)])].flatMap(
            (key) => changes(a[key], b[key], path ? `${path}.${key}` : key),
        );
    }
    return [
        {
            path: path || 'Catálogo',
            before: JSON.stringify(before) ?? '—',
            after: JSON.stringify(after) ?? '—',
        },
    ];
}
</script>

<template>
    <Head title="Catálogo y tarifas · Business" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Catálogo y tarifas"
            description="Lo que vende LAUDA Business y a qué precio. Los importes van en pesos dominicanos, antes de impuestos."
        >
            <div class="business-catalog flex flex-col gap-6">
                <div
                    v-if="errors.length || notice"
                    ref="messages"
                    class="flex flex-col gap-3"
                >
                    <div
                        v-if="errors.length"
                        role="alert"
                        class="flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-[15px] leading-6 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100"
                    >
                        <CircleAlert
                            class="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <div>
                            <p v-for="error in errors" :key="error">
                                {{ friendlyError(error) }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="notice"
                        role="status"
                        class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-[15px] leading-6 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100"
                    >
                        <Check
                            class="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {{ notice }}
                    </p>
                </div>

                <EmptyState
                    v-if="!installed"
                    :icon="Tags"
                    title="Catálogo en preparación"
                    text="La instalación debe completarse antes de cargar y publicar tarifas. Los servicios actuales conservan sus condiciones."
                />

                <EmptyState
                    v-else-if="!selected"
                    :icon="Tags"
                    title="Prepara el catálogo Business"
                    text="La carga inicial crea un borrador con las tarifas acordadas. Revisa productos, impuestos, vigencia y condiciones antes de publicar."
                >
                    <button
                        type="button"
                        :class="panelButton.primary"
                        :disabled="busy"
                        @click="initialize"
                    >
                        Crear catálogo inicial
                    </button>
                </EmptyState>

                <template v-else-if="payload && versionState">
                    <!-- Estado de la versión -->
                    <section
                        aria-label="Versión del catálogo"
                        :class="[
                            panelCard,
                            'flex flex-col gap-4 p-5 lg:flex-row lg:items-start lg:justify-between',
                        ]"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-3">
                                <h2
                                    class="text-lg font-semibold text-slate-950 dark:text-white"
                                >
                                    Versión {{ selected.version }}
                                </h2>
                                <StatusPill :tone="versionState.tone">
                                    {{ versionState.label }}
                                </StatusPill>
                            </div>
                            <p
                                class="mt-1.5 max-w-2xl text-[15px] leading-6 text-slate-600 dark:text-slate-400"
                            >
                                {{ versionState.text }}
                            </p>
                            <p
                                v-if="
                                    selected.effective_at &&
                                    versionState.label !== 'Programada'
                                "
                                class="mt-1 text-sm text-slate-600 dark:text-slate-400"
                            >
                                Vigencia: {{ dateTime(selected.effective_at) }}
                            </p>
                        </div>

                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end lg:shrink-0 lg:justify-end"
                        >
                            <label v-if="versions.length > 1" class="sm:w-56"
                                >Versión<select
                                    :value="selected.id"
                                    :disabled="busy || dirty"
                                    @change="
                                        router.get(base, {
                                            version: (
                                                $event.target as HTMLSelectElement
                                            ).value,
                                        })
                                    "
                                >
                                    <option
                                        v-for="version in versions"
                                        :key="version.id"
                                        :value="version.id"
                                    >
                                        {{ version.version }} ·
                                        {{ statusName(version.status)
                                        }}{{
                                            currentId === version.id
                                                ? ' · Vigente'
                                                : ''
                                        }}
                                    </option>
                                </select></label
                            >
                            <button
                                v-if="editable"
                                type="button"
                                :class="panelButton.dark"
                                :disabled="busy || !dirty"
                                @click="action('save')"
                            >
                                {{ busy ? 'Procesando…' : 'Guardar borrador' }}
                            </button>
                            <button
                                type="button"
                                :class="panelButton.secondary"
                                :disabled="busy || dirty"
                                @click="action('revise')"
                            >
                                Crear nueva revisión
                            </button>
                        </div>
                    </section>

                    <div
                        class="grid gap-6 lg:grid-cols-[13.5rem_minmax(0,1fr)] lg:items-start lg:gap-8"
                    >
                        <!-- Secciones -->
                        <nav
                            aria-label="Secciones del catálogo"
                            class="-mx-4 overflow-x-auto px-4 [scrollbar-width:none] sm:-mx-6 sm:px-6 lg:mx-0 lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden"
                        >
                            <div class="flex gap-1.5 lg:flex-col lg:gap-0.5">
                                <template
                                    v-for="group in sectionGroups"
                                    :key="group.title ?? 'resumen'"
                                >
                                    <p
                                        v-if="group.title"
                                        class="mt-4 mb-1 hidden px-3 text-sm font-semibold text-slate-500 lg:block dark:text-slate-400"
                                    >
                                        {{ group.title }}
                                    </p>
                                    <button
                                        v-for="key in group.keys"
                                        :key="key"
                                        type="button"
                                        :aria-current="
                                            section === key ? 'page' : undefined
                                        "
                                        class="flex min-h-11 shrink-0 items-center justify-between gap-3 rounded-full border px-4 text-[15px] font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 lg:w-full lg:rounded-xl lg:px-3 lg:text-left"
                                        :class="
                                            section === key
                                                ? 'border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950'
                                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100 lg:border-transparent lg:bg-transparent lg:hover:bg-slate-200/60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:lg:border-transparent dark:lg:bg-transparent dark:lg:hover:bg-white/10'
                                        "
                                        @click="section = key"
                                    >
                                        {{ sections[key] }}
                                        <span
                                            v-if="sectionCount(key) !== null"
                                            aria-hidden="true"
                                            class="rounded-full px-1.5 py-0.5 text-xs tabular-nums"
                                            :class="
                                                section === key
                                                    ? 'bg-white/20 dark:bg-slate-950/15'
                                                    : 'bg-slate-200/70 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                            "
                                        >
                                            {{ sectionCount(key) }}
                                        </span>
                                    </button>
                                </template>
                            </div>
                        </nav>

                        <div class="flex min-w-0 flex-col gap-5">
                            <!-- Encabezado de la sección -->
                            <div
                                class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3"
                            >
                                <div class="min-w-0">
                                    <h2
                                        class="text-xl font-semibold text-slate-950 dark:text-white"
                                    >
                                        {{ sections[section] }}
                                    </h2>
                                    <p
                                        class="mt-1 max-w-2xl text-[15px] leading-6 text-slate-600 dark:text-slate-400"
                                    >
                                        {{ sectionHelp[section] }}
                                    </p>
                                </div>
                                <button
                                    v-if="editable && addLabels[section]"
                                    type="button"
                                    :class="panelButton.secondary"
                                    :aria-expanded="adding"
                                    @click="adding = !adding"
                                >
                                    <Plus class="size-4" aria-hidden="true" />
                                    {{ addLabels[section] }}
                                </button>
                            </div>

                            <p
                                v-if="
                                    !editable &&
                                    section !== 'summary' &&
                                    section !== 'quote' &&
                                    section !== 'history'
                                "
                                class="rounded-xl bg-slate-200/60 px-4 py-3 text-sm leading-6 text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                            >
                                Esta versión no se puede editar. Para cambiar
                                algo, pulsa «Crear nueva revisión».
                            </p>

                            <form
                                v-if="adding && editable && addLabels[section]"
                                :class="[
                                    panelCard,
                                    'flex flex-wrap items-end gap-3 p-5',
                                ]"
                                @submit.prevent="addEntry"
                            >
                                <div class="min-w-0 flex-1 basis-64">
                                    <label
                                        >Código del nuevo concepto<input
                                            v-model="newCode"
                                            placeholder="ejemplo_nuevo"
                                    /></label>
                                    <p class="hint mt-1.5">
                                        En minúsculas y sin espacios. Es un
                                        nombre interno que no se cambia después;
                                        el nombre que ve el cliente lo escribes
                                        en la ficha.
                                    </p>
                                </div>
                                <button
                                    type="submit"
                                    :class="panelButton.dark"
                                    :disabled="busy"
                                >
                                    Añadir
                                </button>
                            </form>

                            <!-- RESUMEN -->
                            <template v-if="section === 'summary'">
                                <section
                                    v-if="checklist.length"
                                    aria-labelledby="checklist-title"
                                    :class="panelCard"
                                >
                                    <h3
                                        id="checklist-title"
                                        class="px-5 pt-5 text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Antes de publicar
                                    </h3>
                                    <ul
                                        class="mt-2 divide-y divide-slate-200/80 dark:divide-slate-800"
                                    >
                                        <li
                                            v-for="item in checklist"
                                            :key="item.key"
                                            class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div class="flex items-start gap-3">
                                                <span
                                                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                                                >
                                                    <CircleAlert
                                                        class="size-5"
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                                <div>
                                                    <p
                                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                                    >
                                                        {{ item.title }}
                                                    </p>
                                                    <p class="hint">
                                                        {{ item.text }}
                                                    </p>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                :class="[
                                                    panelButton.secondary,
                                                    'w-full shrink-0 sm:w-auto',
                                                ]"
                                                @click="go(item.section)"
                                            >
                                                Ir a
                                                {{ sections[item.section] }}
                                            </button>
                                        </li>
                                    </ul>
                                </section>

                                <section
                                    aria-labelledby="summary-offers"
                                    class="flex flex-col gap-3"
                                >
                                    <h3
                                        id="summary-offers"
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Precios por oferta
                                    </h3>
                                    <p
                                        v-if="
                                            !Object.keys(payload.offers).length
                                        "
                                        class="hint"
                                    >
                                        Todavía no hay ofertas.
                                    </p>
                                    <article
                                        v-for="(offer, code) in payload.offers"
                                        :key="code"
                                        :class="[panelCard, 'p-5']"
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-x-3 gap-y-2"
                                        >
                                            <h4
                                                class="text-lg font-semibold text-slate-950 dark:text-white"
                                            >
                                                {{ offer.name }}
                                            </h4>
                                            <StatusPill
                                                :tone="
                                                    offer.available
                                                        ? 'good'
                                                        : 'neutral'
                                                "
                                            >
                                                {{
                                                    offer.available
                                                        ? 'Disponible'
                                                        : 'No disponible'
                                                }}
                                            </StatusPill>
                                        </div>
                                        <p class="hint mt-1">
                                            <template
                                                v-if="offer.products.length"
                                            >
                                                Incluye
                                                {{
                                                    offer.products
                                                        .map(productName)
                                                        .join(' · ')
                                                }}.
                                            </template>
                                            <template v-else>
                                                Sin productos asignados.
                                            </template>
                                            <template
                                                v-if="
                                                    offer.pricing_method ===
                                                        'sum' &&
                                                    offer.package_discount_bps
                                                "
                                            >
                                                Descuento de paquete:
                                                {{
                                                    percent(
                                                        offer.package_discount_bps,
                                                    )
                                                }}.
                                            </template>
                                        </p>
                                        <OfferPriceGrid
                                            class="mt-4"
                                            :offer="offer"
                                            :capacities="payload.capacities"
                                        />
                                    </article>
                                </section>

                                <section
                                    aria-labelledby="summary-levels"
                                    class="flex flex-col gap-3"
                                >
                                    <h3
                                        id="summary-levels"
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Qué incluye cada nivel
                                    </h3>
                                    <div
                                        :class="[panelCard, 'overflow-x-auto']"
                                    >
                                        <table class="data-table">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Nivel</th>
                                                    <th
                                                        v-for="dimension in dimensions"
                                                        :key="dimension.code"
                                                        scope="col"
                                                        class="text-right"
                                                    >
                                                        {{ dimension.name }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="(
                                                        capacity, code
                                                    ) in payload.capacities"
                                                    :key="code"
                                                >
                                                    <th scope="row">
                                                        {{ capacity.name }}
                                                    </th>
                                                    <td
                                                        v-for="dimension in dimensions"
                                                        :key="dimension.code"
                                                        class="text-right tabular-nums"
                                                    >
                                                        {{
                                                            capacity[
                                                                dimension.code
                                                            ].toLocaleString(
                                                                'es-DO',
                                                            )
                                                        }}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>

                                <div class="grid gap-5">
                                    <section
                                        aria-labelledby="summary-addons"
                                        class="flex flex-col gap-3"
                                    >
                                        <h3
                                            id="summary-addons"
                                            class="text-base font-semibold text-slate-950 dark:text-white"
                                        >
                                            Adicionales
                                        </h3>
                                        <ul
                                            :class="[
                                                panelCard,
                                                'divide-y divide-slate-200/80 dark:divide-slate-800',
                                            ]"
                                        >
                                            <li
                                                v-for="(
                                                    addon, code
                                                ) in payload.addons"
                                                :key="code"
                                                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-5 py-3.5"
                                            >
                                                <span
                                                    class="text-[15px] font-medium text-slate-900 dark:text-slate-100"
                                                    >{{ addon.name }}</span
                                                >
                                                <span
                                                    class="text-[15px] text-slate-700 tabular-nums dark:text-slate-300"
                                                >
                                                    <strong
                                                        class="font-semibold text-slate-950 dark:text-white"
                                                        >{{
                                                            priceText(
                                                                addon.price_cents,
                                                            )
                                                        }}</strong
                                                    >
                                                    {{ perBlock(addon) }}
                                                </span>
                                            </li>
                                            <li
                                                v-if="
                                                    !Object.keys(payload.addons)
                                                        .length
                                                "
                                                class="hint px-5 py-3.5"
                                            >
                                                No hay adicionales.
                                            </li>
                                        </ul>
                                    </section>

                                    <section
                                        aria-labelledby="summary-implementations"
                                        class="flex flex-col gap-3"
                                    >
                                        <h3
                                            id="summary-implementations"
                                            class="text-base font-semibold text-slate-950 dark:text-white"
                                        >
                                            Implementación
                                        </h3>
                                        <ul
                                            :class="[
                                                panelCard,
                                                'divide-y divide-slate-200/80 dark:divide-slate-800',
                                            ]"
                                        >
                                            <li
                                                v-for="(
                                                    mode, code
                                                ) in payload.implementations"
                                                :key="code"
                                                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-5 py-3.5"
                                            >
                                                <span
                                                    class="text-[15px] font-medium text-slate-900 dark:text-slate-100"
                                                    >{{ mode.name }}</span
                                                >
                                                <span
                                                    class="text-[15px] text-slate-700 tabular-nums dark:text-slate-300"
                                                >
                                                    <strong
                                                        class="font-semibold text-slate-950 dark:text-white"
                                                        >{{
                                                            priceText(
                                                                mode.price_cents,
                                                            )
                                                        }}</strong
                                                    >
                                                    · {{ mode.hours }} h
                                                </span>
                                            </li>
                                            <li
                                                v-if="
                                                    !Object.keys(
                                                        payload.implementations,
                                                    ).length
                                                "
                                                class="hint px-5 py-3.5"
                                            >
                                                No hay modalidades.
                                            </li>
                                        </ul>
                                    </section>
                                </div>

                                <section
                                    aria-labelledby="summary-rules"
                                    class="flex flex-col gap-3"
                                >
                                    <h3
                                        id="summary-rules"
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Condiciones
                                    </h3>
                                    <dl
                                        :class="[
                                            panelCard,
                                            'facts grid gap-px bg-slate-200/80 sm:grid-cols-3 dark:bg-slate-800',
                                        ]"
                                    >
                                        <div>
                                            <dt>Impuesto</dt>
                                            <dd>
                                                {{
                                                    payload.tax_rate === null
                                                        ? 'Pendiente'
                                                        : percent(
                                                              payload.tax_rate *
                                                                  10000,
                                                          )
                                                }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Descuento por pago anual</dt>
                                            <dd>
                                                {{
                                                    percent(
                                                        payload.annual_discount_bps,
                                                    )
                                                }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Validez de una cotización</dt>
                                            <dd>
                                                {{
                                                    payload.quote_valid_days ===
                                                    null
                                                        ? 'Pendiente'
                                                        : count(
                                                              payload.quote_valid_days,
                                                              'día',
                                                              'días',
                                                          )
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                </section>
                            </template>

                            <fieldset
                                v-if="
                                    section !== 'summary' &&
                                    section !== 'quote' &&
                                    section !== 'history'
                                "
                                :disabled="busy"
                                class="flex min-w-0 flex-col gap-4"
                            >
                                <!-- PRODUCTOS -->
                                <template v-if="section === 'products'">
                                    <template
                                        v-for="(
                                            product, code
                                        ) in payload.products"
                                        :key="code"
                                    >
                                        <EditCard
                                            v-if="product"
                                            :title="product.name"
                                            :editable="editable"
                                            :open="isOpen(`products:${code}`)"
                                            @toggle="
                                                toggleCard(`products:${code}`)
                                            "
                                        >
                                            <template #pill>
                                                <StatusPill
                                                    :tone="
                                                        product.available
                                                            ? 'good'
                                                            : 'neutral'
                                                    "
                                                >
                                                    {{
                                                        product.available
                                                            ? 'Disponible'
                                                            : 'No disponible'
                                                    }}
                                                </StatusPill>
                                                <StatusPill
                                                    v-if="!product.service_id"
                                                    tone="waiting"
                                                >
                                                    Sin servicio vinculado
                                                </StatusPill>
                                            </template>
                                            <template #summary>
                                                <p
                                                    class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                                >
                                                    {{
                                                        product.description ||
                                                        'Sin descripción.'
                                                    }}
                                                </p>
                                                <ul
                                                    v-if="
                                                        product.features.length
                                                    "
                                                    class="mt-3 grid gap-x-6 gap-y-1.5 sm:grid-cols-2"
                                                >
                                                    <li
                                                        v-for="feature in product.features"
                                                        :key="feature"
                                                        class="flex items-start gap-2 text-[15px] leading-6 text-slate-800 dark:text-slate-200"
                                                    >
                                                        <Check
                                                            class="mt-1 size-4 shrink-0 text-emerald-600"
                                                            aria-hidden="true"
                                                        />
                                                        {{ feature }}
                                                    </li>
                                                </ul>
                                                <p
                                                    v-if="
                                                        serviceTitle(
                                                            product.service_id,
                                                        )
                                                    "
                                                    class="hint mt-3"
                                                >
                                                    Al contratarlo se activa el
                                                    servicio «{{
                                                        serviceTitle(
                                                            product.service_id,
                                                        )
                                                    }}».
                                                </p>
                                            </template>

                                            <div
                                                class="grid gap-4 md:grid-cols-2"
                                            >
                                                <label
                                                    >Nombre<input
                                                        v-model="
                                                            product.name
                                                        " /></label
                                                ><label
                                                    >Servicio que se
                                                    activa<select
                                                        v-model="
                                                            product.service_id
                                                        "
                                                    >
                                                        <option :value="null">
                                                            Pendiente de
                                                            vincular
                                                        </option>
                                                        <option
                                                            v-for="service in services.filter(
                                                                (item) =>
                                                                    item.service_key ===
                                                                    code,
                                                            )"
                                                            :key="service.id"
                                                            :value="service.id"
                                                        >
                                                            {{ service.title
                                                            }}{{
                                                                service.active
                                                                    ? ''
                                                                    : ' (inactivo)'
                                                            }}
                                                        </option>
                                                    </select></label
                                                >
                                            </div>
                                            <p class="hint -mt-2">
                                                Es el servicio que se enciende
                                                en la cuenta del cliente cuando
                                                contrata este producto.
                                            </p>
                                            <label class="check"
                                                ><input
                                                    v-model="product.available"
                                                    type="checkbox"
                                                />Disponible para nuevas
                                                ofertas</label
                                            ><label
                                                >Descripción<textarea
                                                    v-model="
                                                        product.description
                                                    "
                                                    rows="2"
                                                /></label
                                            ><label
                                                >Funcionalidades incluidas (una
                                                por línea)<textarea
                                                    :value="
                                                        product.features.join(
                                                            '\n',
                                                        )
                                                    "
                                                    rows="4"
                                                    @change="
                                                        product.features =
                                                            features($event)
                                                    "
                                                />
                                            </label>
                                            <p
                                                v-if="code === 'pos'"
                                                class="hint"
                                            >
                                                POS incluye siempre el
                                                e-commerce estándar, sin otra
                                                licencia base.
                                            </p>
                                        </EditCard>
                                    </template>
                                </template>

                                <!-- CAPACIDAD -->
                                <template v-if="section === 'capacities'">
                                    <div :class="panelCard">
                                        <div
                                            class="hidden grid-cols-[1.4fr_repeat(4,1fr)] gap-3 border-b border-slate-200/80 bg-slate-50 px-5 py-3 text-sm font-semibold text-slate-600 md:grid dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400"
                                            aria-hidden="true"
                                        >
                                            <span>Nivel</span>
                                            <span
                                                v-for="dimension in dimensions"
                                                :key="dimension.code"
                                                >{{ dimension.name }}</span
                                            >
                                        </div>
                                        <div
                                            v-for="(
                                                capacity, code
                                            ) in payload.capacities"
                                            :key="code"
                                            class="grid grid-cols-2 gap-3 border-b border-slate-200/80 px-5 py-4 last:border-b-0 md:grid-cols-[1.4fr_repeat(4,1fr)] md:items-center dark:border-slate-800"
                                        >
                                            <template v-if="editable">
                                                <label
                                                    class="col-span-2 md:col-span-1"
                                                    ><span class="md:sr-only"
                                                        >Nivel</span
                                                    ><input
                                                        v-model="
                                                            capacity.name
                                                        " /></label
                                                ><label
                                                    v-for="dimension in dimensions"
                                                    :key="dimension.code"
                                                    ><span class="md:sr-only">{{
                                                        dimension.name
                                                    }}</span
                                                    ><input
                                                        v-model.number="
                                                            capacity[
                                                                dimension.code
                                                            ]
                                                        "
                                                        type="number"
                                                        min="1"
                                                /></label>
                                            </template>
                                            <template v-else>
                                                <p
                                                    class="col-span-2 text-base font-semibold text-slate-950 md:col-span-1 dark:text-white"
                                                >
                                                    {{ capacity.name }}
                                                </p>
                                                <p
                                                    v-for="dimension in dimensions"
                                                    :key="dimension.code"
                                                    class="text-[15px] text-slate-800 tabular-nums dark:text-slate-200"
                                                >
                                                    <span
                                                        class="block text-sm text-slate-600 md:hidden dark:text-slate-400"
                                                        >{{
                                                            dimension.name
                                                        }}</span
                                                    >
                                                    {{
                                                        capacity[
                                                            dimension.code
                                                        ].toLocaleString(
                                                            'es-DO',
                                                        )
                                                    }}
                                                </p>
                                            </template>
                                        </div>
                                    </div>
                                    <p class="hint">
                                        Los documentos se renuevan cada mes,
                                        también en contratos anuales. Usuarios,
                                        cajas y sucursales son límites
                                        simultáneos por empresa en las
                                        soluciones contratadas.
                                    </p>

                                    <article
                                        :class="[panelCard, 'space-y-4 p-5']"
                                    >
                                        <h3
                                            class="text-lg font-semibold text-slate-950 dark:text-white"
                                        >
                                            Cómo se cuenta la capacidad
                                        </h3>
                                        <template
                                            v-if="payload.capacity_policy"
                                        >
                                            <div
                                                v-if="editable"
                                                class="grid max-w-xl gap-3"
                                            >
                                                <label>
                                                    Cupos de usuarios
                                                    <select
                                                        v-model="
                                                            payload
                                                                .capacity_policy
                                                                .users
                                                        "
                                                        aria-describedby="users-count-help"
                                                    >
                                                        <option
                                                            value="shared_identity"
                                                        >
                                                            Un cupo por persona,
                                                            compartido entre
                                                            soluciones
                                                        </option>
                                                        <option
                                                            value="per_solution"
                                                        >
                                                            Un cupo por persona
                                                            y solución
                                                        </option>
                                                    </select>
                                                </label>
                                                <label class="check">
                                                    <input
                                                        v-model="
                                                            payload
                                                                .capacity_policy
                                                                .owner_counts
                                                        "
                                                        type="checkbox"
                                                    />
                                                    Incluir al propietario en el
                                                    conteo de usuarios
                                                </label>
                                            </div>
                                            <p
                                                v-if="editable"
                                                id="users-count-help"
                                                class="hint"
                                            >
                                                La bolsa es por empresa. Al
                                                contar por solución, una persona
                                                con acceso a dos soluciones
                                                ocupa dos cupos de esa misma
                                                bolsa. Solo cuentan accesos
                                                activos.
                                            </p>
                                            <BusinessCapacitySummary
                                                :policy="
                                                    payload.capacity_policy
                                                "
                                            />
                                        </template>
                                        <template v-else>
                                            <p class="hint">
                                                Esta versión todavía no define
                                                cómo contar usuarios, cajas y
                                                sucursales.
                                            </p>
                                            <button
                                                v-if="editable"
                                                type="button"
                                                :class="panelButton.secondary"
                                                @click="
                                                    initializeCapacityPolicy
                                                "
                                            >
                                                Usar propuesta inicial
                                            </button>
                                            <p v-else class="hint">
                                                Crea una revisión para
                                                configurar estas reglas.
                                            </p>
                                        </template>
                                        <p class="hint">
                                            Guarda y publica una nueva versión
                                            para futuras cotizaciones. Las
                                            cotizaciones y contratos existentes
                                            conservan sus reglas.
                                        </p>
                                    </article>
                                </template>

                                <!-- OFERTAS -->
                                <template v-if="section === 'offers'">
                                    <EditCard
                                        v-for="(offer, code) in payload.offers"
                                        :key="code"
                                        :title="offer.name"
                                        :caption="`Código: ${code}`"
                                        :editable="editable"
                                        :open="isOpen(`offers:${code}`)"
                                        @toggle="toggleCard(`offers:${code}`)"
                                    >
                                        <template #pill>
                                            <StatusPill
                                                :tone="
                                                    offer.available
                                                        ? 'good'
                                                        : 'neutral'
                                                "
                                            >
                                                {{
                                                    offer.available
                                                        ? 'Disponible'
                                                        : 'No disponible'
                                                }}
                                            </StatusPill>
                                        </template>
                                        <template #summary>
                                            <div
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <span class="hint"
                                                    >Incluye:</span
                                                >
                                                <span
                                                    v-for="productCode in offer.products"
                                                    :key="productCode"
                                                    class="tag"
                                                    >{{
                                                        productName(productCode)
                                                    }}</span
                                                >
                                                <span
                                                    v-if="
                                                        !offer.products.length
                                                    "
                                                    class="hint"
                                                    >Sin productos
                                                    asignados.</span
                                                >
                                            </div>
                                            <p
                                                v-if="
                                                    offer.pricing_method ===
                                                    'sum'
                                                "
                                                class="hint mt-3"
                                            >
                                                El precio es la suma de sus
                                                productos por separado<template
                                                    v-if="
                                                        offer.package_discount_bps
                                                    "
                                                    >, con
                                                    {{
                                                        percent(
                                                            offer.package_discount_bps,
                                                        )
                                                    }}
                                                    de descuento de
                                                    paquete</template
                                                >.
                                            </p>
                                            <OfferPriceGrid
                                                class="mt-4"
                                                :offer="offer"
                                                :capacities="payload.capacities"
                                            />
                                        </template>

                                        <div class="grid gap-4 md:grid-cols-3">
                                            <label
                                                >Nombre<input
                                                    v-model="
                                                        offer.name
                                                    " /></label
                                            ><label
                                                >Método de precio<select
                                                    v-model="
                                                        offer.pricing_method
                                                    "
                                                    @change="switchMethod(code)"
                                                >
                                                    <option value="own">
                                                        Precio propio
                                                    </option>
                                                    <option value="sum">
                                                        Suma de sus productos
                                                    </option>
                                                </select></label
                                            ><label
                                                v-if="
                                                    offer.pricing_method ===
                                                    'sum'
                                                "
                                                >Descuento de paquete
                                                (%)<BusinessAmountInput
                                                    :model-value="
                                                        offer.package_discount_bps
                                                    "
                                                    @update:model-value="
                                                        offer.package_discount_bps =
                                                            $event ?? 0
                                                    "
                                            /></label>
                                        </div>
                                        <p class="hint -mt-2">
                                            «Precio propio»: la oferta tiene su
                                            precio. «Suma de sus productos»: se
                                            cobra lo que cuestan sus productos
                                            por separado, menos el descuento de
                                            paquete.
                                        </p>
                                        <label class="check"
                                            ><input
                                                v-model="offer.available"
                                                type="checkbox"
                                            />Disponible para nuevas
                                            cotizaciones</label
                                        >
                                        <div
                                            role="group"
                                            aria-label="Productos incluidos"
                                        >
                                            <p class="group-label">
                                                Productos incluidos
                                            </p>
                                            <div
                                                class="mt-1.5 flex flex-wrap gap-2"
                                            >
                                                <label
                                                    v-for="(
                                                        product, productCode
                                                    ) in payload.products"
                                                    :key="productCode"
                                                    class="chip"
                                                    ><input
                                                        v-model="offer.products"
                                                        type="checkbox"
                                                        :value="productCode"
                                                    />{{ product?.name }}</label
                                                >
                                            </div>
                                        </div>

                                        <div
                                            role="group"
                                            aria-label="Precios por nivel"
                                        >
                                            <p class="group-label">
                                                Precios por nivel
                                            </p>
                                            <div
                                                class="mt-1.5 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-950"
                                            >
                                                <div
                                                    class="hidden grid-cols-3 gap-4 border-b border-slate-200 bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-600 md:grid dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400"
                                                    aria-hidden="true"
                                                >
                                                    <span>Nivel</span>
                                                    <span>Mensual (RD$)</span>
                                                    <span
                                                        >Anual (RD$),
                                                        opcional</span
                                                    >
                                                </div>
                                                <div
                                                    v-for="(
                                                        price, level
                                                    ) in offer.levels"
                                                    :key="level"
                                                    class="grid gap-3 border-b border-slate-200 px-4 py-3 last:border-b-0 md:grid-cols-3 md:items-center md:gap-4 dark:border-slate-700"
                                                >
                                                    <label class="check"
                                                        ><input
                                                            v-model="
                                                                price.enabled
                                                            "
                                                            type="checkbox"
                                                        />{{
                                                            payload.capacities[
                                                                level
                                                            ]?.name
                                                        }}</label
                                                    ><label
                                                        v-if="
                                                            offer.pricing_method ===
                                                            'own'
                                                        "
                                                        ><span
                                                            class="md:sr-only"
                                                            >Mensual (RD$)</span
                                                        ><BusinessAmountInput
                                                            v-model="
                                                                price.monthly_cents
                                                            "
                                                    /></label>
                                                    <p v-else class="hint">
                                                        Se suma lo que cuestan
                                                        sus productos en este
                                                        nivel.
                                                    </p>
                                                    <label
                                                        ><span
                                                            class="md:sr-only"
                                                            >Anual (RD$),
                                                            opcional</span
                                                        ><BusinessAmountInput
                                                            v-model="
                                                                price.annual_cents
                                                            "
                                                    /></label>
                                                </div>
                                            </div>
                                            <p class="hint mt-2">
                                                Marca los niveles que se
                                                ofrecen. Un mensual vacío es un
                                                precio pendiente: desactiva ese
                                                nivel antes de publicar. Deja el
                                                anual vacío para calcularlo con
                                                el descuento anual. Un precio
                                                cero es válido.
                                            </p>
                                        </div>
                                    </EditCard>
                                </template>

                                <!-- ADICIONALES -->
                                <template v-if="section === 'addons'">
                                    <EditCard
                                        v-for="(addon, code) in payload.addons"
                                        :key="code"
                                        :title="addon.name"
                                        :editable="editable"
                                        :open="isOpen(`addons:${code}`)"
                                        @toggle="toggleCard(`addons:${code}`)"
                                    >
                                        <template #pill>
                                            <StatusPill
                                                :tone="
                                                    addon.recurring
                                                        ? 'info'
                                                        : 'neutral'
                                                "
                                            >
                                                {{
                                                    addon.recurring
                                                        ? 'Cargo mensual'
                                                        : 'Pago único'
                                                }}
                                            </StatusPill>
                                        </template>
                                        <template #summary>
                                            <p
                                                class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                            >
                                                <strong
                                                    class="text-xl font-bold text-slate-950 tabular-nums dark:text-white"
                                                    >{{
                                                        priceText(
                                                            addon.price_cents,
                                                        )
                                                    }}</strong
                                                >
                                                {{ perBlock(addon) }}
                                            </p>
                                            <p class="hint mt-1.5">
                                                <template v-if="addon.product">
                                                    Solo para ofertas con
                                                    {{
                                                        productName(
                                                            addon.product,
                                                        )
                                                    }}.
                                                </template>
                                                <template v-else>
                                                    Para cualquier oferta.
                                                </template>
                                            </p>
                                        </template>

                                        <div class="grid gap-4 md:grid-cols-3">
                                            <label
                                                >Adicional<input
                                                    v-model="
                                                        addon.name
                                                    " /></label
                                            ><label
                                                >Unidad<input
                                                    v-model="
                                                        addon.unit
                                                    " /></label
                                            ><label
                                                >Tamaño del bloque<input
                                                    v-model.number="
                                                        addon.block_size
                                                    "
                                                    type="number"
                                                    min="1" /></label
                                            ><label
                                                >Precio por bloque
                                                (RD$)<BusinessAmountInput
                                                    v-model="
                                                        addon.price_cents
                                                    " /></label
                                            ><label
                                                >Requiere producto<select
                                                    v-model="addon.product"
                                                >
                                                    <option :value="null">
                                                        Cualquier oferta
                                                    </option>
                                                    <option
                                                        v-for="(
                                                            product, productCode
                                                        ) in payload.products"
                                                        :key="productCode"
                                                        :value="productCode"
                                                    >
                                                        {{ product?.name }}
                                                    </option>
                                                </select></label
                                            ><label class="check md:self-end"
                                                ><input
                                                    v-model="addon.recurring"
                                                    type="checkbox"
                                                    @change="
                                                        !addon.recurring &&
                                                        (addon.capacity = {})
                                                    "
                                                />Cargo recurrente
                                                mensual</label
                                            >
                                        </div>
                                        <p class="hint -mt-2">
                                            El bloque es la cantidad que se
                                            vende de una vez: con unidad
                                            «documento» y tamaño 500, el precio
                                            es por cada 500 documentos.
                                        </p>
                                        <div
                                            v-if="addon.recurring"
                                            role="group"
                                            aria-label="Capacidad que suma cada unidad"
                                        >
                                            <p class="group-label">
                                                Capacidad que suma cada unidad
                                            </p>
                                            <div
                                                class="mt-1.5 grid grid-cols-2 items-end gap-4 md:grid-cols-4"
                                            >
                                                <label
                                                    v-for="dimension in dimensions"
                                                    :key="dimension.code"
                                                    >{{ dimension.name }} por
                                                    unidad<input
                                                        :value="
                                                            addon.capacity[
                                                                dimension.code
                                                            ] ?? 0
                                                        "
                                                        type="number"
                                                        min="0"
                                                        @input="
                                                            addon.capacity[
                                                                dimension.code
                                                            ] = Number(
                                                                (
                                                                    $event.target as HTMLInputElement
                                                                ).value,
                                                            )
                                                        "
                                                /></label>
                                            </div>
                                        </div>
                                        <p v-else class="hint">
                                            Pago único. No concede capacidad
                                            recurrente.
                                        </p>
                                    </EditCard>
                                </template>

                                <!-- IMPLEMENTACIÓN -->
                                <template v-if="section === 'implementations'">
                                    <EditCard
                                        v-for="(
                                            mode, code
                                        ) in payload.implementations"
                                        :key="code"
                                        :title="mode.name"
                                        :editable="editable"
                                        :open="
                                            isOpen(`implementations:${code}`)
                                        "
                                        @toggle="
                                            toggleCard(
                                                `implementations:${code}`,
                                            )
                                        "
                                    >
                                        <template #summary>
                                            <p
                                                class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                            >
                                                <strong
                                                    class="text-xl font-bold text-slate-950 tabular-nums dark:text-white"
                                                    >{{
                                                        priceText(
                                                            mode.price_cents,
                                                        )
                                                    }}</strong
                                                >
                                                en un solo pago ·
                                                {{
                                                    count(
                                                        mode.hours,
                                                        'hora incluida',
                                                        'horas incluidas',
                                                    )
                                                }}
                                            </p>
                                            <p
                                                v-if="mode.scope"
                                                class="mt-2 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                            >
                                                {{ mode.scope }}
                                            </p>
                                            <div
                                                class="mt-3 flex flex-wrap items-center gap-2"
                                            >
                                                <span class="hint"
                                                    >Se ofrece con:</span
                                                >
                                                <span
                                                    v-for="offerCode in mode.offers"
                                                    :key="offerCode"
                                                    class="tag"
                                                    >{{
                                                        offerName(offerCode)
                                                    }}</span
                                                >
                                                <span
                                                    v-if="!mode.offers.length"
                                                    class="hint"
                                                    >ninguna oferta.</span
                                                >
                                            </div>
                                        </template>

                                        <div class="grid gap-4 md:grid-cols-3">
                                            <label
                                                >Modalidad<input
                                                    v-model="
                                                        mode.name
                                                    " /></label
                                            ><label
                                                >Pago único
                                                (RD$)<BusinessAmountInput
                                                    v-model="
                                                        mode.price_cents
                                                    " /></label
                                            ><label
                                                >Horas incluidas<input
                                                    v-model.number="mode.hours"
                                                    type="number"
                                                    min="0"
                                            /></label>
                                        </div>
                                        <label
                                            >Alcance incluido<textarea
                                                v-model="mode.scope"
                                                rows="3"
                                            />
                                        </label>
                                        <div
                                            role="group"
                                            aria-label="Ofertas con esta tarifa de implementación"
                                        >
                                            <p class="group-label">
                                                Ofertas con esta tarifa de
                                                implementación
                                            </p>
                                            <div
                                                class="mt-1.5 flex flex-wrap gap-2"
                                            >
                                                <label
                                                    v-for="(
                                                        offer, offerCode
                                                    ) in payload.offers"
                                                    :key="offerCode"
                                                    class="chip"
                                                >
                                                    <input
                                                        v-model="mode.offers"
                                                        type="checkbox"
                                                        :value="offerCode"
                                                    />{{ offer.name }}
                                                </label>
                                            </div>
                                        </div>
                                    </EditCard>
                                </template>

                                <!-- DESCUENTOS -->
                                <template v-if="section === 'discounts'">
                                    <EmptyState
                                        v-if="
                                            !Object.keys(payload.discounts)
                                                .length
                                        "
                                        :icon="Tags"
                                        title="No hay descuentos adicionales"
                                        :text="
                                            editable
                                                ? 'Pulsa «Agregar descuento» para crear una promoción o una condición para una empresa.'
                                                : 'Esta versión no tiene promociones ni condiciones particulares.'
                                        "
                                    />
                                    <EditCard
                                        v-for="(
                                            discount, code
                                        ) in payload.discounts"
                                        :key="code"
                                        :title="discount.name"
                                        :editable="editable"
                                        :open="isOpen(`discounts:${code}`)"
                                        @toggle="
                                            toggleCard(`discounts:${code}`)
                                        "
                                    >
                                        <template #pill>
                                            <StatusPill tone="info">
                                                {{
                                                    percent(
                                                        discount.percent_bps,
                                                    )
                                                }}
                                                de descuento
                                            </StatusPill>
                                        </template>
                                        <template #summary>
                                            <p
                                                class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                            >
                                                {{
                                                    discount.company_id
                                                        ? `Solo para la empresa n.º ${discount.company_id}.`
                                                        : 'Promoción general.'
                                                }}
                                                <template
                                                    v-if="
                                                        discount.starts_at ||
                                                        discount.ends_at
                                                    "
                                                >
                                                    Vigencia:
                                                    {{
                                                        dateTime(
                                                            discount.starts_at,
                                                        ) || 'sin inicio'
                                                    }}
                                                    a
                                                    {{
                                                        dateTime(
                                                            discount.ends_at,
                                                        ) || 'sin fin'
                                                    }}.
                                                </template>
                                            </p>
                                            <p
                                                v-if="discount.reason"
                                                class="mt-2 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                            >
                                                {{ discount.reason }}
                                            </p>
                                            <div
                                                class="mt-3 flex flex-wrap items-center gap-2"
                                            >
                                                <span class="hint"
                                                    >Se aplica a:</span
                                                >
                                                <span
                                                    v-for="offerCode in discount.offers"
                                                    :key="offerCode"
                                                    class="tag"
                                                    >{{
                                                        offerName(offerCode)
                                                    }}</span
                                                >
                                                <span
                                                    v-if="
                                                        !discount.offers.length
                                                    "
                                                    class="hint"
                                                    >ninguna oferta.</span
                                                >
                                            </div>
                                            <p class="hint mt-2">
                                                {{
                                                    discount.compatible_annual
                                                        ? 'Se suma al descuento anual.'
                                                        : 'No se suma al descuento anual.'
                                                }}
                                                {{
                                                    discount.compatible_package
                                                        ? 'Se puede usar en paquetes.'
                                                        : 'No se puede usar en paquetes.'
                                                }}
                                            </p>
                                        </template>

                                        <div class="grid gap-4 md:grid-cols-3">
                                            <label
                                                >Nombre<input
                                                    v-model="
                                                        discount.name
                                                    " /></label
                                            ><label
                                                >Descuento
                                                (%)<BusinessAmountInput
                                                    :model-value="
                                                        discount.percent_bps
                                                    "
                                                    @update:model-value="
                                                        discount.percent_bps =
                                                            $event ?? 0
                                                    " /></label
                                            ><label
                                                >Número de empresa
                                                (opcional)<input
                                                    type="number"
                                                    min="1"
                                                    :value="discount.company_id"
                                                    @input="
                                                        discount.company_id =
                                                            nullableInteger(
                                                                $event,
                                                            )
                                                    " /></label
                                            ><label
                                                >Empieza<input
                                                    type="datetime-local"
                                                    :value="
                                                        localDate(
                                                            discount.starts_at,
                                                        )
                                                    "
                                                    @input="
                                                        setDiscountDate(
                                                            code,
                                                            'starts_at',
                                                            $event,
                                                        )
                                                    " /></label
                                            ><label
                                                >Termina<input
                                                    type="datetime-local"
                                                    :value="
                                                        localDate(
                                                            discount.ends_at,
                                                        )
                                                    "
                                                    @input="
                                                        setDiscountDate(
                                                            code,
                                                            'ends_at',
                                                            $event,
                                                        )
                                                    "
                                            /></label>
                                        </div>
                                        <p class="hint -mt-2">
                                            Sin número de empresa es una
                                            promoción general. Las fechas de
                                            inicio y de fin son obligatorias,
                                            igual que el motivo; usan la hora de
                                            este equipo.
                                        </p>
                                        <label
                                            >Motivo y condiciones<textarea
                                                v-model="discount.reason"
                                                rows="2"
                                            />
                                        </label>
                                        <div
                                            class="flex flex-wrap gap-x-6 gap-y-1"
                                        >
                                            <label class="check"
                                                ><input
                                                    v-model="
                                                        discount.compatible_annual
                                                    "
                                                    type="checkbox"
                                                />Compatible con
                                                anualidad</label
                                            ><label class="check"
                                                ><input
                                                    v-model="
                                                        discount.compatible_package
                                                    "
                                                    type="checkbox"
                                                />Compatible con paquetes</label
                                            >
                                        </div>
                                        <div
                                            role="group"
                                            aria-label="Ofertas compatibles"
                                        >
                                            <p class="group-label">
                                                Ofertas compatibles
                                            </p>
                                            <div
                                                class="mt-1.5 flex flex-wrap gap-2"
                                            >
                                                <label
                                                    v-for="(
                                                        offer, offerCode
                                                    ) in payload.offers"
                                                    :key="offerCode"
                                                    class="chip"
                                                    ><input
                                                        v-model="
                                                            discount.offers
                                                        "
                                                        type="checkbox"
                                                        :value="offerCode"
                                                    />{{ offer.name }}</label
                                                >
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            :class="panelButton.secondary"
                                            @click="
                                                delete payload.discounts[code]
                                            "
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            Quitar del borrador
                                        </button>
                                    </EditCard>
                                </template>

                                <!-- CONDICIONES -->
                                <template v-if="section === 'general'">
                                    <article
                                        :class="[panelCard, 'space-y-4 p-5']"
                                    >
                                        <h3
                                            class="text-lg font-semibold text-slate-950 dark:text-white"
                                        >
                                            Reglas de precio
                                        </h3>
                                        <div
                                            v-if="editable"
                                            class="grid gap-4 md:grid-cols-3"
                                        >
                                            <label
                                                >Moneda<input
                                                    :value="payload.currency"
                                                    disabled /></label
                                            ><label
                                                >Zona horaria<input
                                                    v-model="
                                                        payload.timezone
                                                    " /></label
                                            ><label
                                                >Validez de cotización
                                                (días)<input
                                                    type="number"
                                                    min="1"
                                                    :value="
                                                        payload.quote_valid_days
                                                    "
                                                    placeholder="Pendiente"
                                                    @input="
                                                        payload.quote_valid_days =
                                                            nullableInteger(
                                                                $event,
                                                            )
                                                    " /></label
                                            ><label
                                                >Descuento anual
                                                (%)<BusinessAmountInput
                                                    :model-value="
                                                        payload.annual_discount_bps
                                                    "
                                                    @update:model-value="
                                                        payload.annual_discount_bps =
                                                            $event ?? 0
                                                    " /></label
                                            ><label
                                                >Tasa de impuesto (%)<input
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    :value="
                                                        payload.tax_rate ===
                                                        null
                                                            ? null
                                                            : payload.tax_rate *
                                                              100
                                                    "
                                                    placeholder="Pendiente"
                                                    @input="
                                                        payload.tax_rate =
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value === ''
                                                                ? null
                                                                : Number(
                                                                      (
                                                                          $event.target as HTMLInputElement
                                                                      ).value,
                                                                  ) / 100
                                                    "
                                            /></label>
                                        </div>
                                        <dl
                                            v-else
                                            class="facts -mx-5 grid gap-px border-y border-slate-200/80 bg-slate-200/80 sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-800"
                                        >
                                            <div>
                                                <dt>Moneda</dt>
                                                <dd>{{ payload.currency }}</dd>
                                            </div>
                                            <div>
                                                <dt>Zona horaria</dt>
                                                <dd>{{ payload.timezone }}</dd>
                                            </div>
                                            <div>
                                                <dt>Validez de cotización</dt>
                                                <dd>
                                                    {{
                                                        payload.quote_valid_days ===
                                                        null
                                                            ? 'Pendiente'
                                                            : count(
                                                                  payload.quote_valid_days,
                                                                  'día',
                                                                  'días',
                                                              )
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Descuento anual</dt>
                                                <dd>
                                                    {{
                                                        percent(
                                                            payload.annual_discount_bps,
                                                        )
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Tasa de impuesto</dt>
                                                <dd>
                                                    {{
                                                        payload.tax_rate ===
                                                        null
                                                            ? 'Pendiente'
                                                            : percent(
                                                                  payload.tax_rate *
                                                                      10000,
                                                              )
                                                    }}
                                                </dd>
                                            </div>
                                        </dl>
                                        <p class="hint">
                                            El precio anual explícito sustituye
                                            la fórmula del software. Los
                                            adicionales recurrentes conservan el
                                            descuento anual configurado; los
                                            pagos únicos se calculan por
                                            separado.
                                        </p>
                                    </article>

                                    <article
                                        :class="[panelCard, 'space-y-3 p-5']"
                                    >
                                        <h3
                                            class="text-lg font-semibold text-slate-950 dark:text-white"
                                        >
                                            Condiciones comerciales
                                        </h3>
                                        <label v-if="editable"
                                            ><span class="sr-only"
                                                >Condiciones comerciales</span
                                            ><textarea
                                                v-model="payload.terms"
                                                rows="6"
                                                placeholder="Condiciones, alcance y reglas aplicables a la cotización."
                                            />
                                        </label>
                                        <p
                                            v-else
                                            class="text-[15px] leading-6 whitespace-pre-line text-slate-700 dark:text-slate-300"
                                        >
                                            {{
                                                payload.terms ||
                                                'Sin condiciones escritas.'
                                            }}
                                        </p>
                                    </article>
                                </template>
                            </fieldset>

                            <!-- PUBLICACIÓN -->
                            <section
                                v-if="section === 'general'"
                                :class="[panelCard, 'space-y-4 p-5']"
                            >
                                <h3
                                    class="text-lg font-semibold text-slate-950 dark:text-white"
                                >
                                    Publicación
                                </h3>
                                <p class="hint">
                                    Publicar habilita esta versión para nuevas
                                    cotizaciones desde su vigencia. Las
                                    cotizaciones y contratos anteriores
                                    conservan sus valores.
                                </p>
                                <template v-if="editable">
                                    <div
                                        class="flex flex-col gap-3 sm:flex-row sm:items-end"
                                    >
                                        <label class="sm:max-w-md sm:flex-1"
                                            >Fecha de inicio (opcional)<input
                                                v-model="effectiveAt"
                                                type="datetime-local"
                                                :disabled="busy"
                                        /></label>
                                        <button
                                            type="button"
                                            :class="panelButton.primary"
                                            :disabled="busy || dirty"
                                            @click="action('publish')"
                                        >
                                            {{
                                                effectiveAt
                                                    ? 'Programar publicación'
                                                    : 'Publicar ahora'
                                            }}
                                        </button>
                                    </div>
                                    <p class="hint">
                                        Déjala vacía para publicar ahora. La
                                        fecha usa la hora de este equipo.
                                    </p>
                                    <p
                                        v-if="dirty"
                                        class="text-sm font-medium text-amber-800 dark:text-amber-300"
                                    >
                                        Guarda el borrador antes de publicar.
                                    </p>
                                </template>
                                <details
                                    v-else-if="selected.status === 'published'"
                                    class="rounded-xl border border-slate-200 p-4 dark:border-slate-700"
                                >
                                    <summary
                                        class="cursor-pointer text-[15px] font-semibold"
                                    >
                                        Retirar esta versión
                                    </summary>
                                    <p
                                        class="my-3 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                    >
                                        Impedirá nuevas cotizaciones de esta
                                        versión. No reactiva versiones
                                        anteriores ni modifica cotizaciones
                                        emitidas. Para retirar una sola oferta,
                                        crea una revisión, deshabilítala y
                                        publica la revisión.
                                    </p>
                                    <button
                                        type="button"
                                        :class="panelButton.primary"
                                        :disabled="busy"
                                        @click="action('retire')"
                                    >
                                        Confirmar retiro de versión
                                        {{ selected.version }}
                                    </button>
                                </details>
                            </section>

                            <!-- COTIZADOR -->
                            <section
                                v-if="section === 'quote'"
                                class="flex flex-col gap-4"
                            >
                                <p class="hint">
                                    Usa los valores guardados de la versión
                                    {{ selected.version }}. La simulación no
                                    realiza cobros ni activa servicios.
                                </p>
                                <article :class="[panelCard, 'space-y-4 p-5']">
                                    <h3
                                        class="text-lg font-semibold text-slate-950 dark:text-white"
                                    >
                                        1. Empresa
                                    </h3>
                                    <p class="hint">
                                        Búscala para poder emitirle la
                                        cotización. Sin empresa solo se simula
                                        el precio.
                                    </p>
                                    <form
                                        class="flex flex-wrap items-end gap-3"
                                        @submit.prevent="searchCompanies"
                                    >
                                        <label class="min-w-0 flex-1 basis-56"
                                            >Buscar empresa<input
                                                v-model="companySearch"
                                                placeholder="Nombre de empresa"
                                                minlength="2" /></label
                                        ><button
                                            :class="panelButton.secondary"
                                            :disabled="
                                                busy || companySearch.length < 2
                                            "
                                        >
                                            Buscar</button
                                        ><label
                                            v-if="companies.length"
                                            class="min-w-0 flex-1 basis-64"
                                            >Empresa<select v-model="companyId">
                                                <option :value="null">
                                                    Sin empresa (solo
                                                    simulación)
                                                </option>
                                                <option
                                                    v-for="company in companies"
                                                    :key="company.id"
                                                    :value="company.id"
                                                >
                                                    {{ company.name }} · #{{
                                                        company.id
                                                    }}{{
                                                        company.active
                                                            ? ''
                                                            : ' (inactiva)'
                                                    }}
                                                </option>
                                            </select></label
                                        >
                                    </form>
                                </article>

                                <form
                                    :class="[panelCard, 'space-y-4 p-5']"
                                    @submit.prevent="preview"
                                >
                                    <h3
                                        class="text-lg font-semibold text-slate-950 dark:text-white"
                                    >
                                        2. Qué se cotiza
                                    </h3>
                                    <div
                                        class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4"
                                    >
                                        <label
                                            >Producto o paquete<select
                                                v-model="selection.offer"
                                            >
                                                <option
                                                    v-for="(
                                                        offer, code
                                                    ) in payload.offers"
                                                    :key="code"
                                                    :value="code"
                                                    :disabled="!offer.available"
                                                >
                                                    {{ offer.name }}
                                                </option>
                                            </select></label
                                        ><label
                                            >Nivel<select
                                                v-model="selection.level"
                                            >
                                                <option
                                                    v-for="(
                                                        capacity, code
                                                    ) in payload.capacities"
                                                    :key="code"
                                                    :value="code"
                                                    :disabled="
                                                        !payload.offers[
                                                            selection.offer
                                                        ]?.levels[code]?.enabled
                                                    "
                                                >
                                                    {{ capacity.name }}
                                                </option>
                                            </select></label
                                        ><label
                                            >Periodicidad<select
                                                v-model="selection.cycle"
                                            >
                                                <option value="monthly">
                                                    Mensual
                                                </option>
                                                <option value="yearly">
                                                    Anual
                                                </option>
                                            </select></label
                                        ><label
                                            >Implementación<select
                                                v-model="
                                                    selection.implementation
                                                "
                                            >
                                                <option
                                                    v-for="(
                                                        mode, code
                                                    ) in payload.implementations"
                                                    :key="code"
                                                    :value="code"
                                                    :disabled="
                                                        !mode.offers.includes(
                                                            selection.offer,
                                                        )
                                                    "
                                                >
                                                    {{ mode.name }}
                                                </option>
                                            </select></label
                                        >
                                    </div>
                                    <div
                                        class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3"
                                    >
                                        <label
                                            v-for="(
                                                addon, code
                                            ) in payload.addons"
                                            :key="code"
                                            >{{ addon.name }} (cantidad de
                                            bloques)<input
                                                v-model.number="
                                                    selection.addons[code]
                                                "
                                                type="number"
                                                min="0"
                                                placeholder="0" /></label
                                        ><label
                                            >Promoción o condición<select
                                                v-model="selection.discount"
                                            >
                                                <option :value="null">
                                                    Sin descuento adicional
                                                </option>
                                                <option
                                                    v-for="(
                                                        discount, code
                                                    ) in payload.discounts"
                                                    :key="code"
                                                    :value="code"
                                                >
                                                    {{ discount.name }}
                                                </option>
                                            </select></label
                                        >
                                    </div>
                                    <div
                                        class="flex flex-wrap items-center gap-3"
                                    >
                                        <button
                                            :class="panelButton.dark"
                                            :disabled="busy || dirty"
                                        >
                                            Calcular cotización
                                        </button>
                                        <p
                                            v-if="dirty"
                                            class="text-sm font-medium text-amber-800 dark:text-amber-300"
                                        >
                                            Guarda tus cambios para simularlos.
                                        </p>
                                    </div>
                                </form>

                                <div
                                    v-if="result"
                                    aria-live="polite"
                                    :class="[panelCard, 'space-y-5 p-5']"
                                >
                                    <h3
                                        class="text-lg font-semibold text-slate-950 dark:text-white"
                                    >
                                        3. Resultado
                                    </h3>
                                    <div class="grid gap-4 md:grid-cols-2">
                                        <div
                                            class="rounded-xl bg-slate-100 p-4 dark:bg-slate-900"
                                        >
                                            <p class="hint">
                                                Recurrencia
                                                {{
                                                    result.billing_cycle ===
                                                    'yearly'
                                                        ? 'anual'
                                                        : 'mensual'
                                                }}
                                                antes de impuestos
                                            </p>
                                            <p
                                                class="mt-1 text-[28px] leading-9 font-bold tracking-tight text-slate-950 tabular-nums dark:text-white"
                                            >
                                                {{
                                                    money(
                                                        result.recurring_cents,
                                                    )
                                                }}
                                            </p>
                                        </div>
                                        <div
                                            class="rounded-xl bg-slate-100 p-4 dark:bg-slate-900"
                                        >
                                            <p class="hint">
                                                Implementación y adicionales
                                                únicos antes de impuestos
                                            </p>
                                            <p
                                                class="mt-1 text-[28px] leading-9 font-bold tracking-tight text-slate-950 tabular-nums dark:text-white"
                                            >
                                                {{
                                                    money(result.one_time_cents)
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <p
                                        class="text-[15px] text-slate-700 tabular-nums dark:text-slate-300"
                                    >
                                        Descuento anual:
                                        {{
                                            money(result.annual_discount_cents)
                                        }}
                                        · Descuento adicional:
                                        {{
                                            money(
                                                result.commercial_discount_cents,
                                            )
                                        }}
                                    </p>
                                    <dl
                                        class="facts grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 md:grid-cols-4 dark:border-slate-700 dark:bg-slate-700"
                                    >
                                        <div
                                            v-for="dimension in dimensions"
                                            :key="dimension.code"
                                        >
                                            <dt>{{ dimension.name }}</dt>
                                            <dd>
                                                {{
                                                    result.capacity[
                                                        dimension.code
                                                    ]
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                    <BusinessCapacitySummary
                                        :policy="result.capacity_policy"
                                        :has-pos="
                                            result.pos_includes_standard_ecommerce
                                        "
                                    />
                                    <p
                                        v-if="!result.taxes"
                                        class="rounded-xl bg-amber-50 px-4 py-3 text-[15px] leading-6 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
                                    >
                                        Impuestos pendientes de configurar. No
                                        se puede emitir hasta publicar
                                        condiciones completas.
                                    </p>
                                    <div
                                        v-else
                                        class="space-y-1 text-[15px] text-slate-700 tabular-nums dark:text-slate-300"
                                    >
                                        <p>
                                            Impuesto recurrente:
                                            {{
                                                money(
                                                    result.taxes.recurring
                                                        .tax_amount * 100,
                                                )
                                            }}
                                            · Total recurrente:
                                            <strong
                                                class="font-semibold text-slate-950 dark:text-white"
                                                >{{
                                                    money(
                                                        result.taxes.recurring
                                                            .line_total * 100,
                                                    )
                                                }}</strong
                                            >
                                        </p>
                                        <p>
                                            Impuesto único:
                                            {{
                                                money(
                                                    result.taxes.one_time
                                                        .tax_amount * 100,
                                                )
                                            }}
                                            · Total único:
                                            <strong
                                                class="font-semibold text-slate-950 dark:text-white"
                                                >{{
                                                    money(
                                                        result.taxes.one_time
                                                            .line_total * 100,
                                                    )
                                                }}</strong
                                            >
                                        </p>
                                    </div>
                                    <div
                                        v-if="result.recommendation"
                                        class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700"
                                    >
                                        <p
                                            class="text-[15px] leading-6 text-slate-800 dark:text-slate-200"
                                        >
                                            El nivel
                                            {{ result.recommendation.name }}
                                            cubre esta capacidad y ahorra
                                            {{
                                                money(
                                                    result.recommendation
                                                        .savings_cents,
                                                )
                                            }}
                                            por período.
                                        </p>
                                        <button
                                            type="button"
                                            :class="panelButton.secondary"
                                            :disabled="busy"
                                            @click="
                                                selection = JSON.parse(
                                                    JSON.stringify(
                                                        result.recommendation
                                                            .selection,
                                                    ),
                                                )
                                            "
                                        >
                                            Revisar esta alternativa
                                        </button>
                                    </div>
                                    <div
                                        v-if="result.transition_requires_review"
                                        class="space-y-4"
                                    >
                                        <template
                                            v-if="
                                                result.transition_review
                                                    ?.eligible
                                            "
                                        >
                                            <BusinessTransitionSummary
                                                :plan="result.transition_review"
                                            />
                                            <label for="transition-target">
                                                <span
                                                    >Suscripción que se
                                                    conservará</span
                                                >
                                                <select
                                                    id="transition-target"
                                                    v-model="transitionTarget"
                                                    :disabled="
                                                        busy || !!quoteId
                                                    "
                                                >
                                                    <option
                                                        :value="null"
                                                        disabled
                                                    >
                                                        Selecciona una
                                                        suscripción
                                                    </option>
                                                    <option
                                                        v-for="source in result
                                                            .transition_review
                                                            .subscriptions"
                                                        :key="source.id"
                                                        :value="source.id"
                                                    >
                                                        #{{ source.id }} ·
                                                        {{
                                                            source.billing_cycle ===
                                                            'yearly'
                                                                ? 'Anual'
                                                                : 'Mensual'
                                                        }}
                                                    </option>
                                                </select>
                                            </label>
                                            <label
                                                class="transition-consent min-h-11 cursor-pointer text-[15px] leading-6"
                                            >
                                                <input
                                                    id="transition-confirmed"
                                                    v-model="
                                                        transitionConfirmed
                                                    "
                                                    type="checkbox"
                                                    :disabled="
                                                        busy || !!quoteId
                                                    "
                                                    class="mt-1 shrink-0"
                                                />
                                                <span
                                                    >He revisado los períodos y
                                                    propongo consolidar al
                                                    vencer lo pagado, con
                                                    crédito, devolución y
                                                    prorrateo de cero. La
                                                    empresa deberá aceptar estas
                                                    condiciones.</span
                                                >
                                            </label>
                                        </template>
                                        <div
                                            v-else
                                            role="status"
                                            class="space-y-2 border-t border-slate-200 pt-4 text-[15px] leading-6 dark:border-slate-700"
                                        >
                                            <p class="font-semibold">
                                                La transición requiere revisión
                                            </p>
                                            <p>
                                                {{
                                                    result.transition_review
                                                        ?.reason ??
                                                    'Revisa los servicios y períodos pagados antes de emitir.'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <p class="hint">
                                        El inicio de nuevos cargos se define en
                                        contratación y entrada en operación.
                                    </p>
                                    <button
                                        type="button"
                                        :class="panelButton.primary"
                                        :disabled="
                                            busy ||
                                            !companyId ||
                                            selected.id !== currentId ||
                                            !transitionReady ||
                                            !!quoteId
                                        "
                                        @click="issue"
                                    >
                                        Emitir cotización con estas condiciones
                                    </button>
                                    <p
                                        v-if="
                                            !companyId ||
                                            selected.id !== currentId
                                        "
                                        class="hint"
                                    >
                                        {{
                                            selected.id !== currentId
                                                ? 'Solo se emiten cotizaciones con la versión vigente.'
                                                : 'Elige una empresa en el paso 1 para poder emitirla.'
                                        }}
                                    </p>
                                    <p
                                        v-if="quoteId"
                                        class="text-[15px] font-medium break-all"
                                    >
                                        Cotización: {{ quoteId }}
                                    </p>
                                </div>
                            </section>

                            <!-- HISTORIAL -->
                            <section
                                v-if="section === 'history'"
                                class="flex flex-col gap-6"
                            >
                                <div class="flex flex-col gap-3">
                                    <h3
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Cambios de esta versión
                                    </h3>
                                    <p v-if="!audit.length" class="hint">
                                        No hay cambios registrados.
                                    </p>
                                    <details
                                        v-for="entry in audit"
                                        :key="entry.id"
                                        :class="[panelCard, 'group']"
                                    >
                                        <summary
                                            class="flex min-h-14 cursor-pointer flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3"
                                        >
                                            <span
                                                class="text-base font-semibold text-slate-950 dark:text-white"
                                                >{{
                                                    eventName(entry.event)
                                                }}</span
                                            >
                                            <span class="hint"
                                                >{{
                                                    entry.user?.name ??
                                                    'Sistema'
                                                }}
                                                ·
                                                {{
                                                    dateTime(entry.created_at)
                                                }}</span
                                            >
                                        </summary>
                                        <div
                                            class="overflow-x-auto border-t border-slate-200/80 dark:border-slate-800"
                                        >
                                            <table class="data-table">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">
                                                            Campo
                                                        </th>
                                                        <th scope="col">
                                                            Anterior
                                                        </th>
                                                        <th scope="col">
                                                            Nuevo
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr
                                                        v-for="change in changes(
                                                            entry.data.before,
                                                            entry.data.after,
                                                        )"
                                                        :key="change.path"
                                                    >
                                                        <td>
                                                            {{ change.path }}
                                                        </td>
                                                        <td
                                                            class="max-w-sm break-words"
                                                        >
                                                            {{ change.before }}
                                                        </td>
                                                        <td
                                                            class="max-w-sm break-words"
                                                        >
                                                            {{ change.after }}
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </details>
                                </div>

                                <div class="flex flex-col gap-3">
                                    <h3
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Cotizaciones emitidas recientemente
                                    </h3>
                                    <p v-if="!quotes.length" class="hint">
                                        Todavía no se han emitido cotizaciones.
                                    </p>
                                    <ul
                                        v-else
                                        :class="[
                                            panelCard,
                                            'divide-y divide-slate-200/80 dark:divide-slate-800',
                                        ]"
                                    >
                                        <li
                                            v-for="quote in quotes"
                                            :key="quote.id"
                                        >
                                            <a
                                                class="flex items-center gap-3 px-5 py-4 transition-colors hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-slate-500 dark:hover:bg-slate-900"
                                                :href="`${base}/quotes/${quote.id}`"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                <span class="min-w-0 flex-1">
                                                    <span
                                                        class="block text-base font-semibold break-all text-slate-950 dark:text-white"
                                                        >{{
                                                            quote.public_id
                                                        }}</span
                                                    >
                                                    <span class="hint block"
                                                        >Empresa #{{
                                                            quote.company_id
                                                        }}
                                                        · válida hasta
                                                        {{
                                                            dateTime(
                                                                quote.valid_until,
                                                            )
                                                        }}</span
                                                    >
                                                </span>
                                                <ExternalLink
                                                    class="size-4 shrink-0 text-slate-500"
                                                    aria-hidden="true"
                                                />
                                                <span class="sr-only"
                                                    >(se abre en otra
                                                    pestaña)</span
                                                >
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </section>
                        </div>
                    </div>

                    <!-- Cambios sin guardar, siempre a la vista -->
                    <div
                        v-if="editable && dirty"
                        role="status"
                        class="fixed inset-x-4 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-30 md:inset-x-auto md:right-6 md:bottom-6"
                    >
                        <div
                            class="flex items-center justify-between gap-4 rounded-2xl bg-slate-950 py-2.5 pr-2.5 pl-4 text-white shadow-xl ring-1 ring-white/10 dark:bg-white dark:text-slate-950"
                        >
                            <span class="text-[15px] font-medium"
                                >Tienes cambios sin guardar</span
                            >
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-xl bg-white px-4 text-[15px] font-semibold text-slate-950 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:opacity-60 dark:bg-slate-950 dark:text-white dark:hover:bg-slate-800"
                                :disabled="busy"
                                @click="action('save')"
                            >
                                Guardar ahora
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </PortalPage>
    </AppLayout>
</template>

<style scoped>
@reference '../../../../css/app.css';

/* Campos: etiqueta arriba, control de 44 px y letra de 15 px. */
.business-catalog label {
    @apply block text-sm font-semibold text-slate-800 dark:text-slate-200;
}
.business-catalog input:not([type='checkbox']),
.business-catalog select,
.business-catalog textarea {
    @apply mt-1.5 block min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-[15px] font-normal text-slate-950 placeholder:text-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 disabled:bg-slate-100 disabled:text-slate-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-900;
}
.business-catalog .check {
    @apply flex min-h-11 cursor-pointer items-center gap-2.5 font-medium;
}
.business-catalog input[type='checkbox'] {
    @apply size-5 shrink-0 accent-slate-950 dark:accent-white;
}
.business-catalog .transition-consent {
    @apply flex items-start gap-3 font-normal;
}
.business-catalog .hint {
    @apply text-sm leading-6 font-normal text-slate-600 dark:text-slate-400;
}
.business-catalog .group-label {
    @apply text-sm font-semibold text-slate-800 dark:text-slate-200;
}

/* Opción marcable con forma de pastilla. */
.business-catalog .chip {
    @apply inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-slate-300 bg-white px-4 text-[15px] font-medium text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200;
}
.business-catalog .chip:has(input:checked) {
    @apply border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950;
}
.business-catalog .chip input[type='checkbox'] {
    @apply accent-[#F53003];
}
.business-catalog .tag {
    @apply inline-flex min-h-8 items-center rounded-full bg-slate-100 px-3 text-sm font-medium text-slate-800 dark:bg-slate-800 dark:text-slate-200;
}

/* Datos sueltos: nombre pequeño y valor grande. */
.business-catalog .facts > div {
    @apply bg-white px-5 py-4 dark:bg-slate-950;
}
.business-catalog .facts dt {
    @apply text-sm font-semibold text-slate-600 dark:text-slate-400;
}
.business-catalog .facts dd {
    @apply mt-1 text-xl leading-7 font-bold text-slate-950 tabular-nums dark:text-white;
}

.business-catalog .data-table {
    @apply w-full text-left text-[15px];
}
.business-catalog .data-table th,
.business-catalog .data-table td {
    @apply border-b border-slate-200/80 px-5 py-3 align-top dark:border-slate-800;
}
.business-catalog .data-table thead th {
    @apply bg-slate-50 text-sm font-semibold text-slate-600 dark:bg-slate-900 dark:text-slate-400;
}
.business-catalog .data-table tbody th {
    @apply font-semibold text-slate-950 dark:text-white;
}
.business-catalog .data-table tbody tr:last-child th,
.business-catalog .data-table tbody tr:last-child td {
    @apply border-b-0;
}
</style>
