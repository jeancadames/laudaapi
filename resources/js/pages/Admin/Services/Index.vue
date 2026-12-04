<!-- resources/js/Pages/Admin/Services/Index.vue -->
<script setup lang="ts">
/**
 * Servicios (administración): las opciones de una categoría y sus precios.
 *
 * Cada opción se lee como ficha —estado, forma de cobro y precio— y sus
 * campos se abren con «Editar». La lógica de guardado, rangos y bundle es la
 * misma; cambia la presentación.
 */
import { Head, router } from '@inertiajs/vue3'
import { Boxes, CircleAlert, Plus, Search, Trash2 } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'

import EditCard from '@/components/panel/EditCard.vue'
import EmptyState from '@/components/panel/EmptyState.vue'
import FilterPills from '@/components/panel/FilterPills.vue'
import StatusPill from '@/components/panel/StatusPill.vue'
import { panelButton, panelCard } from '@/components/panel/ui'
import PortalPage from '@/components/portal/PortalPage.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { formatMoney } from '@/lib/portalFormat'
import { dashboard } from '@/routes'
import services from '@/routes/admin/services'
import type { BreadcrumbItem } from '@/types'

type BillingModel = 'flat' | 'per_user' | 'seat_block' | 'usage'
type BillingCycle = 'monthly' | 'yearly'

type PricingTier = {
    id?: number
    billing_cycle: BillingCycle
    min_quantity: number
    max_quantity: number | null
    price: string | number
    currency: string
    active: boolean
    sort_order: number
}

type BundleCandidate = {
    id: number
    title: string
    service_key: string | null
    parent_id: number | null
    currency: string
    billable: boolean
    active: boolean
}

type BundleItemDraft = {
    id?: number | null
    service_id: number | string
    required: boolean
    sort_order: number
}

type BundleRuleDraft = {
    id?: number | null
    code: string
    name: string
    discount_type: 'percentage' | 'fixed_amount'
    discount_value: string | number
    currency: string | null
    priority: number
    active: boolean
}

type BundleConfig = {
    enabled: boolean
    items: BundleItemDraft[]
    rules: BundleRuleDraft[]
}

type StatusFilter = 'all' | 'active' | 'inactive'

const DEFAULT_PARENT = 'api-facturacion-electronica'

type ServiceRow = {
    id: number
    title: string
    slug: string
    href: string | null
    icon: string | null
    badge: string | null

    short_description: string

    active: boolean
    billable: boolean
    type: 'core' | 'addon' | 'usage' | 'external'
    billing_model: BillingModel
    currency: string

    monthly_price: string | number
    yearly_price: string | number

    unit_name: string
    included_units: string | number
    unit_price: string | number
    overage_unit_price: string | number

    block_size: number | null
    pricing_tiers: PricingTier[]
    bundle: BundleConfig
    sort_order: number
}

const props = defineProps<{
    parent: {
        id: number
        title: string
        slug: string
        active: boolean
        billable: boolean
        monthly_price: number | null
        yearly_price: number | null
        billing_model: BillingModel
        sort_order: number
    }
    children: any[]
    bundle_candidates: BundleCandidate[]
}>()

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Servicios', href: services.index({ parent: DEFAULT_PARENT }).url },
    { title: props.parent.title, href: services.index({ parent: props.parent.slug }).url },
]

// Loading indicator
const isLoading = ref(false)
let unsubs: Array<() => void> = []
onMounted(() => {
    const start = router.on('start', () => (isLoading.value = true))
    const finish = router.on('finish', () => (isLoading.value = false))
    unsubs = [ start, finish ]
})
onBeforeUnmount(() => unsubs.forEach((u) => u()))

// Filters
const search = ref('')
const status = ref<StatusFilter>('all')
const filterBilling = ref<BillingModel | 'all'>('all')

/** Formas de cobro, con el nombre que se muestra y una frase de ayuda. */
const billingModels: Record<BillingModel, { label: string; help: string }> = {
    flat: {
        label: 'Precio fijo',
        help: 'Un precio por la opción, sin importar cuántas personas la usen.',
    },
    per_user: {
        label: 'Por usuario',
        help: 'El precio mensual y el anual son por cada usuario.',
    },
    seat_block: {
        label: 'Por rangos de usuarios',
        help: 'El precio depende del rango en el que cae la cantidad de usuarios.',
    },
    usage: {
        label: 'Por consumo',
        help: 'Incluye una cantidad de unidades y cobra cada unidad adicional.',
    },
}
const billingKeys = Object.keys(billingModels) as BillingModel[]

// Helpers
function normalizeRow(c: any): ServiceRow {
    return {
        id: c.id,
        title: c.title ?? '',
        slug: c.slug ?? '',
        href: c.href ?? null,
        icon: c.icon ?? null,
        badge: c.badge ?? null,

        short_description: c.short_description ?? '',

        active: !!c.active,
        billable: c.billable ?? true,
        type: (c.type ?? 'addon') as ServiceRow[ 'type' ],
        billing_model: (c.billing_model ?? 'flat') as BillingModel,
        currency: String(c.currency ?? 'DOP').toUpperCase(),

        monthly_price: c.monthly_price ?? '',
        yearly_price: c.yearly_price ?? '',

        unit_name: c.unit_name ?? '',
        included_units: c.included_units ?? '',
        unit_price: '',
        overage_unit_price: c.overage_unit_price ?? '',

        block_size: c.block_size ?? null,
        pricing_tiers: (c.pricing_tiers ?? []).map((tier: any) => ({
            id: tier.id,
            billing_cycle: tier.billing_cycle,
            min_quantity: Number(tier.min_quantity ?? 1),
            max_quantity:
                tier.max_quantity === null || tier.max_quantity === undefined
                    ? null
                    : Number(tier.max_quantity),
            price: tier.price ?? '',
            currency: String(tier.currency ?? c.currency ?? 'DOP').toUpperCase(),
            active: tier.active ?? true,
            sort_order: Number(tier.sort_order ?? 0),
        })),
        bundle: {
            enabled: Boolean(c.bundle?.enabled ?? false),
            items: (c.bundle?.items ?? []).map((item: any, index: number) => ({
                id: item.id ?? null,
                service_id: Number(item.service_id),
                required: Boolean(item.required ?? false),
                sort_order: Number(item.sort_order ?? index),
            })),
            rules: (c.bundle?.rules ?? []).map((rule: any) => ({
                id: rule.id ?? null,
                code: String(rule.code ?? ''),
                name: String(rule.name ?? ''),
                discount_type: (rule.discount_type ?? 'percentage') as BundleRuleDraft['discount_type'],
                discount_value: rule.discount_value ?? 0,
                currency: rule.currency ?? null,
                priority: Number(rule.priority ?? 0),
                active: Boolean(rule.active ?? false),
            })),
        },
        sort_order: c.sort_order ?? 0,
    }
}

function toNullableNumber(v: any) {
    if (v === null || v === undefined) return null
    const s = String(v).trim()
    if (s === '') return null
    const n = Number(s)
    return Number.isFinite(n) ? n : null
}

function toIntOrDefault(v: any, def = 0) {
    const s = String(v ?? '').trim()
    if (s === '') return def
    const n = Number(s)
    return Number.isFinite(n) ? Math.max(0, Math.floor(n)) : def
}

function summarizeErrors(errors: any) {
    if (!errors) return ''
    const keys = Object.keys(errors)
    if (!keys.length) return ''
    const k = keys[ 0 ]
    const val = errors[ k ]
    if (Array.isArray(val)) return val[ 0 ]
    return String(val)
}

/** Snapshot plano (evita DataCloneError por proxies) */
function snapshotRow(row: ServiceRow): ServiceRow {
    return {
        id: row.id,
        title: row.title,
        slug: row.slug,
        href: row.href,
        icon: row.icon,
        badge: row.badge,

        short_description: row.short_description,

        active: row.active,
        billable: row.billable,
        type: row.type,
        billing_model: row.billing_model,
        currency: row.currency,

        monthly_price: row.monthly_price,
        yearly_price: row.yearly_price,

        unit_name: row.unit_name,
        included_units: row.included_units,
        unit_price: row.unit_price,
        overage_unit_price: row.overage_unit_price,

        block_size: row.block_size,
        pricing_tiers: row.pricing_tiers.map((tier) => ({
            ...tier,
        })),
        // El bundle va en la fila: así «Deshacer cambios» también lo restaura.
        bundle: {
            enabled: Boolean(row.bundle.enabled),
            items: row.bundle.items.map((item) => ({
                id: item.id ?? null,
                service_id: item.service_id,
                required: Boolean(item.required),
                sort_order: Number(item.sort_order ?? 0),
            })),
            rules: row.bundle.rules.map((rule) => ({
                id: rule.id ?? null,
                code: String(rule.code ?? ''),
                name: String(rule.name ?? ''),
                discount_type: rule.discount_type,
                discount_value: rule.discount_value,
                currency: rule.currency ?? null,
                priority: Number(rule.priority ?? 0),
                active: Boolean(rule.active),
            })),
        },
        sort_order: row.sort_order,
    }
}

function applySnapshot(target: ServiceRow, snap: ServiceRow) {
    Object.assign(target, snapshotRow(snap))
}

// Local editable rows
const rows = reactive<ServiceRow[]>(
    (props.children || []).map((c) => normalizeRow(c))
)

// snapshot para reset
const originalById = reactive(new Map<number, ServiceRow>())
rows.forEach((r) => originalById.set(r.id, snapshotRow(r)))

// errores por fila
const rowErrors = reactive<Record<number, string>>({})
const busyIds = reactive(new Set<number>())

// debounce (client-side)
let t: number | null = null
watch(search, () => {
    if (t) window.clearTimeout(t)
    t = window.setTimeout(() => { }, 250)
})

const filteredRows = computed(() => {
    const q = search.value.trim().toLowerCase()

    return rows
        .filter((r) => {
            if (status.value === 'active' && !r.active) return false
            if (status.value === 'inactive' && r.active) return false
            if (filterBilling.value !== 'all' && r.billing_model !== filterBilling.value) return false
            if (!q) return true
            return (r.title || '').toLowerCase().includes(q)
                || (r.slug || '').toLowerCase().includes(q)
                || (r.short_description || '').toLowerCase().includes(q)
        })
        .slice()
        .sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0))
})

const statusOptions = computed(() => ([
    { value: 'all' as const, label: 'Todas', count: rows.length },
    { value: 'active' as const, label: 'Activas', count: rows.filter((r) => r.active).length },
    { value: 'inactive' as const, label: 'Inactivas', count: rows.filter((r) => !r.active).length },
]))

const hasFilters = computed(() =>
    !!search.value.trim() || status.value !== 'all' || filterBilling.value !== 'all',
)

function clearFilters() {
    search.value = ''
    status.value = 'all'
    filterBilling.value = 'all'
}

// Una opción creada llega en `children`: se suma a la lista sin perder lo
// que se esté editando en las demás.
watch(() => props.children, (children) => {
    for (const child of children ?? []) {
        if (rows.some((row) => row.id === child.id)) continue
        const row = normalizeRow(child)
        rows.push(row)
        originalById.set(row.id, snapshotRow(row))
    }
})

/** Fichas abiertas para editar. */
const openIds = ref(new Set<number>())
function toggleOpen(id: number) {
    const next = new Set(openIds.value)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    openIds.value = next
}

/** Hay cambios en la ficha que todavía no se guardaron. */
function isDirty(row: ServiceRow): boolean {
    const original = originalById.get(row.id)

    return !!original && JSON.stringify(snapshotRow(row)) !== JSON.stringify(original)
}

const plural = (word: string) =>
    /[aeiouáéíóú]$/i.test(word) ? `${word}s` : `${word}es`

const hasPrice = (value: string | number | null | undefined) =>
    value !== null && value !== undefined && String(value).trim() !== ''

/** «1 a 5 usuarios», «16 usuarios o más». */
function tierRange(tier: PricingTier): string {
    return tier.max_quantity === null || String(tier.max_quantity).trim() === ''
        ? `${tier.min_quantity} usuarios o más`
        : `${tier.min_quantity} a ${tier.max_quantity} usuarios`
}

// Actions
function addPricingTier(
    row: ServiceRow,
    billingCycle: BillingCycle,
) {
    const sameCycle = row.pricing_tiers.filter(
        (tier) => tier.billing_cycle === billingCycle,
    )

    const previousMax = sameCycle.reduce<number>(
        (max, tier) => {
            if (tier.max_quantity === null) return max
            return Math.max(max, Number(tier.max_quantity))
        },
        0,
    )

    row.pricing_tiers.push({
        billing_cycle: billingCycle,
        min_quantity: previousMax > 0 ? previousMax + 1 : 1,
        max_quantity: null,
        price: '',
        currency: 'DOP',
        active: true,
        sort_order: sameCycle.length,
    })
}

function removePricingTier(
    row: ServiceRow,
    index: number,
) {
    row.pricing_tiers.splice(index, 1)
}

function availableBundleCandidates(
    row: ServiceRow,
    itemIndex: number,
): BundleCandidate[] {
    const currentId = Number(row.bundle.items[itemIndex]?.service_id ?? 0)
    const used = new Set(
        row.bundle.items
            .map((item) => Number(item.service_id))
            .filter((id) => id > 0 && id !== currentId),
    )

    return (props.bundle_candidates ?? []).filter((candidate) =>
        candidate.id !== row.id
        && !used.has(candidate.id)
    )
}

function toggleBundleEnabled(row: ServiceRow) {
    row.bundle.enabled = !row.bundle.enabled

    if (!row.bundle.enabled) {
        row.bundle.rules.forEach((rule) => {
            rule.active = false
        })
    }
}

function addBundleItem(row: ServiceRow) {
    const used = new Set(
        row.bundle.items.map((item) => Number(item.service_id)),
    )

    const candidate = (props.bundle_candidates ?? []).find((service) =>
        service.id !== row.id
        && !used.has(service.id)
    )

    if (!candidate) return

    row.bundle.enabled = true
    row.bundle.items.push({
        id: null,
        service_id: candidate.id,
        required: true,
        sort_order: row.bundle.items.length,
    })
}

function removeBundleItem(row: ServiceRow, index: number) {
    row.bundle.items.splice(index, 1)
    row.bundle.items.forEach((item, itemIndex) => {
        item.sort_order = itemIndex
    })
}

function addBundleRule(row: ServiceRow) {
    row.bundle.enabled = true
    row.bundle.rules.push({
        id: null,
        code: `BUNDLE-${row.id}-${row.bundle.rules.length + 1}`,
        name: `${row.title} bundle`,
        discount_type: 'percentage',
        discount_value: 10,
        currency: null,
        priority: 0,
        active: false,
    })
}

function removeBundleRule(row: ServiceRow, index: number) {
    row.bundle.rules.splice(index, 1)
}

function normalizeBundleRuleCurrency(
    row: ServiceRow,
    rule: BundleRuleDraft,
) {
    if (rule.discount_type === 'percentage') {
        rule.currency = null
        return
    }

    if (!rule.currency) {
        rule.currency = row.currency || 'DOP'
    }
}

function bundleSummary(row: ServiceRow): string {
    if (!row.bundle.enabled) {
        return 'No configurado'
    }

    const required = row.bundle.items.filter(
        (item) => item.required,
    ).length

    const activeRules = row.bundle.rules.filter(
        (rule) => rule.active,
    ).length

    return `${row.bundle.items.length} componentes · ${required} obligatorios · ${activeRules} reglas activas`
}

function toggleActive(row: ServiceRow) {
    busyIds.add(row.id)
    delete rowErrors[ row.id ]

    router.patch(
        services.toggle({ service: row.id }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => busyIds.delete(row.id),
            onError: () => (rowErrors[ row.id ] = 'No se pudo cambiar el estado.'),
            onSuccess: () => {
                row.active = !row.active
                originalById.set(row.id, snapshotRow(row))
            },
        },
    )
}

function saveRow(row: ServiceRow) {
    busyIds.add(row.id)
    delete rowErrors[ row.id ]

    const payload: any = {
        title: row.title,
        href: row.href || null,
        badge: row.badge || null,
        icon: row.icon || null,

        short_description: (row.short_description || '').trim() || null,

        active: !!row.active,
        billable: !!row.billable,
        type: row.type,
        billing_model: row.billing_model,

        monthly_price: toNullableNumber(row.monthly_price),
        yearly_price: toNullableNumber(row.yearly_price),

        sort_order: Number.isFinite(row.sort_order) ? row.sort_order : 0,
    }

    if (row.billing_model === 'seat_block') {
        payload.monthly_price = null
        payload.yearly_price = null
        payload.block_size = null
        payload.unit_name = 'usuario'
        payload.included_units = null
        payload.overage_unit_price = null
        payload.pricing_tiers = row.pricing_tiers.map((tier) => ({
            billing_cycle: tier.billing_cycle,
            min_quantity: Number(tier.min_quantity),
            max_quantity:
                tier.max_quantity === null || String(tier.max_quantity).trim() === ''
                    ? null
                    : Number(tier.max_quantity),
            price: toNullableNumber(tier.price),
            currency: String(tier.currency || 'DOP').toUpperCase(),
            active: !!tier.active,
            sort_order: Number(tier.sort_order ?? 0),
        }))
    } else if (row.billing_model === 'usage') {
        payload.unit_name = (row.unit_name || 'units').trim()
        payload.included_units = toIntOrDefault(row.included_units, 0)
        payload.overage_unit_price = toNullableNumber(row.overage_unit_price)
        payload.block_size = null
    } else {
        payload.block_size = null
        payload.unit_name = null
        payload.included_units = null
        payload.overage_unit_price = null
    }

    const bundlePayload = {
        enabled: Boolean(row.bundle.enabled),
        items: row.bundle.enabled
            ? row.bundle.items.map((item, index) => ({
                service_id: Number(item.service_id),
                required: Boolean(item.required),
                sort_order: index,
            }))
            : [],
        rules: row.bundle.enabled
            ? row.bundle.rules.map((rule) => ({
                id: rule.id ?? null,
                code: String(rule.code || '').trim().toUpperCase(),
                name: String(rule.name || '').trim(),
                discount_type: rule.discount_type,
                discount_value:
                    toNullableNumber(rule.discount_value) ?? 0,
                currency:
                    rule.discount_type === 'fixed_amount'
                        ? String(
                            rule.currency
                            || row.currency
                            || 'DOP',
                        ).toUpperCase()
                        : null,
                priority: toIntOrDefault(
                    rule.priority,
                    0,
                ),
                active: Boolean(rule.active),
            }))
            : [],
    }

    router.patch(
        services.update({ service: row.id }).url,
        { ...payload, bundle: bundlePayload },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => busyIds.delete(row.id),
            onError: (errors) => (rowErrors[ row.id ] = summarizeErrors(errors) || 'No se pudo guardar.'),
            onSuccess: () => originalById.set(row.id, snapshotRow(row)),
        },
    )
}

function resetRow(id: number) {
    const orig = originalById.get(id)
    if (!orig) return

    const target = rows.find(r => r.id === id)
    if (!target) return

    applySnapshot(target, orig)
    delete rowErrors[ id ]
}

/* -------------------------------------------------------------------------- */
/* Create child (inline) - ✅ debe estar a nivel superior para el template     */
/* -------------------------------------------------------------------------- */

const showCreate = ref(false)
const creating = ref(false)
const createErrors = reactive<Record<string, string>>({})
const create = reactive({
    title: '',
    slug: '',
    short_description: '',
    billing_model: 'flat' as BillingModel,
    type: 'addon' as ServiceRow[ 'type' ],
    monthly_price: '' as any,
    yearly_price: '' as any,
    sort_order: 0,
})

function resetCreate() {
    create.title = ''
    create.slug = ''
    create.short_description = ''
    create.billing_model = 'flat'
    create.type = 'addon'
    create.monthly_price = ''
    create.yearly_price = ''
    create.sort_order = 0
    Object.keys(createErrors).forEach(k => delete createErrors[ k ])
}

function createChild() {
    creating.value = true
    Object.keys(createErrors).forEach((k) => delete createErrors[ k ])

    router.post(
        services.storeChild({ parent: props.parent.slug }).url,
        {
            title: create.title,
            slug: create.slug,
            short_description: (create.short_description || '').trim() || null,
            type: create.type,
            billing_model: create.billing_model,
            monthly_price: toNullableNumber(create.monthly_price),
            yearly_price: toNullableNumber(create.yearly_price),
            sort_order: create.sort_order ?? 0,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (creating.value = false),
            onError: (errors) => Object.assign(createErrors, errors || {}),
            onSuccess: () => {
                router.reload({ only: [ 'children' ] })
                resetCreate()
                showCreate.value = false
            },
        },
    )
}
</script>

<template>
    <Head :title="`Servicios • ${props.parent.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            eyebrow="Servicios"
            :title="props.parent.title"
            description="Las opciones que se venden dentro de este servicio, con su precio y su forma de cobro."
        >
            <template #actions>
                <button
                    type="button"
                    :class="panelButton.primary"
                    :aria-expanded="showCreate"
                    @click="showCreate = !showCreate"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    {{ showCreate ? 'Cerrar' : 'Agregar opción' }}
                </button>
            </template>

            <div class="panel-form flex flex-col gap-6">
                <!-- Nueva opción -->
                <form
                    v-if="showCreate"
                    :class="[panelCard, 'space-y-4 p-5']"
                    @submit.prevent="createChild"
                >
                    <h2
                        class="text-lg font-semibold text-slate-950 dark:text-white"
                    >
                        Nueva opción
                    </h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label
                                >Nombre<input
                                    v-model="create.title"
                                    :aria-invalid="!!createErrors.title"
                            /></label>
                            <p v-if="createErrors.title" class="field-error">
                                {{ createErrors.title }}
                            </p>
                        </div>
                        <div>
                            <label
                                >Identificador<input
                                    v-model="create.slug"
                                    placeholder="pos-basico"
                                    :aria-invalid="!!createErrors.slug"
                            /></label>
                            <p v-if="createErrors.slug" class="field-error">
                                {{ createErrors.slug }}
                            </p>
                            <p v-else class="hint mt-1">
                                En minúsculas y sin espacios. No se cambia
                                después.
                            </p>
                        </div>
                        <div class="md:col-span-2">
                            <label
                                >Descripción corta<input
                                    v-model="create.short_description"
                                    maxlength="160"
                                    placeholder="Resumen de una línea"
                                    :aria-invalid="
                                        !!createErrors.short_description
                                    "
                            /></label>
                            <p
                                v-if="createErrors.short_description"
                                class="field-error"
                            >
                                {{ createErrors.short_description }}
                            </p>
                        </div>
                    </div>
                    <div class="grid items-end gap-4 md:grid-cols-3">
                        <label
                            >Forma de cobro<select
                                v-model="create.billing_model"
                            >
                                <option
                                    v-for="key in billingKeys"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ billingModels[key].label }}
                                </option>
                            </select></label
                        ><label
                            >Mensual (DOP)<input
                                v-model="create.monthly_price"
                                inputmode="decimal"
                                placeholder="1500.00" /></label
                        ><label
                            >Anual (DOP)<input
                                v-model="create.yearly_price"
                                inputmode="decimal"
                                placeholder="15000.00"
                        /></label>
                    </div>
                    <p class="hint">
                        {{ billingModels[create.billing_model].help }} Los
                        rangos y el consumo se configuran después, en la ficha.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            :class="panelButton.dark"
                            :disabled="creating"
                        >
                            {{ creating ? 'Creando…' : 'Crear' }}
                        </button>
                        <button
                            type="button"
                            :class="panelButton.secondary"
                            @click="resetCreate"
                        >
                            Limpiar
                        </button>
                    </div>
                </form>

                <!-- Filtros -->
                <div
                    v-if="rows.length"
                    class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
                >
                    <FilterPills
                        v-model="status"
                        label="Filtrar por estado"
                        :options="statusOptions"
                    />
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <label
                            >Forma de cobro<select v-model="filterBilling">
                                <option value="all">Todas</option>
                                <option
                                    v-for="key in billingKeys"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ billingModels[key].label }}
                                </option>
                            </select></label
                        >
                        <label
                            >Buscar
                            <span class="relative block">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 mt-[3px] size-4 -translate-y-1/2 text-slate-500"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="search"
                                    type="search"
                                    placeholder="Nombre o descripción"
                                    class="pl-9 sm:w-64"
                                />
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Sin opciones -->
                <EmptyState
                    v-if="filteredRows.length === 0"
                    :icon="Boxes"
                    :title="
                        hasFilters
                            ? 'Ninguna opción coincide'
                            : 'Este servicio todavía no tiene opciones'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Agrega la primera opción para poder ponerle precio.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        :class="panelButton.secondary"
                        @click="clearFilters"
                    >
                        Quitar filtros
                    </button>
                    <button
                        v-else-if="!showCreate"
                        type="button"
                        :class="panelButton.secondary"
                        @click="showCreate = true"
                    >
                        Agregar opción
                    </button>
                </EmptyState>

                <!-- Opciones -->
                <div v-else class="flex flex-col gap-4">
                    <EditCard
                        v-for="row in filteredRows"
                        :key="row.id"
                        :title="row.title"
                        :caption="`Identificador: ${row.slug}`"
                        editable
                        :open="openIds.has(row.id)"
                        @toggle="toggleOpen(row.id)"
                    >
                        <template #pill>
                            <StatusPill :tone="row.active ? 'good' : 'neutral'">
                                {{ row.active ? 'Activa' : 'Inactiva' }}
                            </StatusPill>
                            <StatusPill tone="info">
                                {{ billingModels[row.billing_model].label }}
                            </StatusPill>
                            <StatusPill v-if="isDirty(row)" tone="waiting">
                                Cambios sin guardar
                            </StatusPill>
                        </template>

                        <template #summary>
                            <p
                                class="text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                            >
                                {{
                                    row.short_description || 'Sin descripción.'
                                }}
                            </p>

                            <!-- Precio, según la forma de cobro -->
                            <ul
                                v-if="row.billing_model === 'seat_block'"
                                class="mt-3 grid max-w-md gap-y-1"
                            >
                                <li
                                    v-for="(tier, tierIndex) in row.pricing_tiers"
                                    :key="tierIndex"
                                    class="flex items-baseline justify-between gap-3 text-[15px]"
                                    :class="
                                        tier.active
                                            ? 'text-slate-800 dark:text-slate-200'
                                            : 'text-slate-500 line-through'
                                    "
                                >
                                    <span>{{ tierRange(tier) }}</span>
                                    <span class="tabular-nums">
                                        <strong class="font-semibold">{{
                                            hasPrice(tier.price)
                                                ? formatMoney(
                                                      tier.price,
                                                      tier.currency,
                                                  )
                                                : 'Sin precio'
                                        }}</strong>
                                        {{
                                            tier.billing_cycle === 'yearly'
                                                ? 'al año'
                                                : 'al mes'
                                        }}
                                    </span>
                                </li>
                                <li
                                    v-if="!row.pricing_tiers.length"
                                    class="text-[15px] font-semibold text-amber-800 dark:text-amber-300"
                                >
                                    Sin rangos de precio.
                                </li>
                            </ul>
                            <p
                                v-else
                                class="mt-3 text-[15px] leading-7 text-slate-700 dark:text-slate-300"
                            >
                                <template v-if="hasPrice(row.monthly_price)">
                                    <strong
                                        class="text-xl font-bold text-slate-950 tabular-nums dark:text-white"
                                        >{{
                                            formatMoney(
                                                row.monthly_price,
                                                row.currency,
                                            )
                                        }}</strong
                                    >
                                    al
                                    mes{{
                                        row.billing_model === 'per_user'
                                            ? ' por usuario'
                                            : ''
                                    }}
                                </template>
                                <span
                                    v-else
                                    class="font-semibold text-amber-800 dark:text-amber-300"
                                    >Sin precio mensual</span
                                >
                                <template v-if="hasPrice(row.yearly_price)">
                                    ·
                                    {{
                                        formatMoney(
                                            row.yearly_price,
                                            row.currency,
                                        )
                                    }}
                                    al año
                                </template>
                            </p>
                            <p
                                v-if="row.billing_model === 'usage'"
                                class="hint mt-1"
                            >
                                Incluye {{ row.included_units || 0 }}
                                {{ row.unit_name ? plural(row.unit_name) : 'unidades' }}<template
                                    v-if="hasPrice(row.overage_unit_price)"
                                    >; cada {{ row.unit_name || 'unidad' }} adicional cuesta
                                    {{
                                        formatMoney(
                                            row.overage_unit_price,
                                            row.currency,
                                        )
                                    }}</template
                                >.
                            </p>
                            <p v-if="row.bundle.enabled" class="hint mt-2">
                                Bundle comercial: {{ bundleSummary(row) }}.
                            </p>
                            <p
                                v-if="rowErrors[row.id]"
                                role="alert"
                                class="field-error mt-2"
                            >
                                {{ rowErrors[row.id] }}
                            </p>
                        </template>

                        <!-- Campos -->
                        <div
                            class="grid gap-4 md:grid-cols-[minmax(0,1fr)_8rem]"
                        >
                            <label
                                >Descripción corta<input
                                    v-model="row.short_description"
                                    maxlength="160"
                                    placeholder="Resumen corto para catálogo" /></label
                            ><label
                                >Orden<input
                                    v-model.number="row.sort_order"
                                    type="number"
                                    min="0"
                            /></label>
                        </div>

                        <div class="grid items-end gap-4 md:grid-cols-3">
                            <label
                                >Forma de cobro<select
                                    v-model="row.billing_model"
                                >
                                    <option
                                        v-for="key in billingKeys"
                                        :key="key"
                                        :value="key"
                                    >
                                        {{ billingModels[key].label }}
                                    </option>
                                </select></label
                            >
                            <template v-if="row.billing_model !== 'seat_block'">
                                <label
                                    >Mensual ({{ row.currency }})<input
                                        v-model="row.monthly_price"
                                        inputmode="decimal"
                                        placeholder="Sin precio" /></label
                                ><label
                                    >Anual ({{ row.currency }})<input
                                        v-model="row.yearly_price"
                                        inputmode="decimal"
                                        placeholder="Sin precio"
                                /></label>
                            </template>
                        </div>
                        <p class="hint -mt-2">
                            {{ billingModels[row.billing_model].help }}
                        </p>

                        <!-- Rangos de usuarios -->
                        <div
                            v-if="row.billing_model === 'seat_block'"
                            role="group"
                            aria-label="Rangos de usuarios"
                            class="space-y-3"
                        >
                            <div
                                class="flex flex-wrap items-end justify-between gap-3"
                            >
                                <div>
                                    <p class="group-label">
                                        Rangos de usuarios
                                    </p>
                                    <p class="hint">
                                        El precio sale del rango que
                                        corresponde al ciclo y a la cantidad de
                                        usuarios.
                                    </p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        :class="panelButton.secondary"
                                        @click="addPricingTier(row, 'monthly')"
                                    >
                                        + Rango mensual
                                    </button>
                                    <button
                                        type="button"
                                        :class="panelButton.secondary"
                                        @click="addPricingTier(row, 'yearly')"
                                    >
                                        + Rango anual
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="row.pricing_tiers.length"
                                class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-950"
                            >
                                <div
                                    class="hidden grid-cols-[1.1fr_0.8fr_0.8fr_1fr_0.7fr_auto_auto] gap-3 border-b border-slate-200 bg-slate-50 px-4 py-2.5 text-sm font-semibold text-slate-600 lg:grid dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400"
                                    aria-hidden="true"
                                >
                                    <span>Ciclo</span>
                                    <span>Desde</span>
                                    <span>Hasta</span>
                                    <span>Precio</span>
                                    <span>Moneda</span>
                                    <span class="w-24">Estado</span>
                                    <span class="w-11"></span>
                                </div>
                                <div
                                    v-for="(tier, tierIndex) in row.pricing_tiers"
                                    :key="`${row.id}-${tier.billing_cycle}-${tierIndex}`"
                                    class="grid grid-cols-2 items-end gap-3 border-b border-slate-200 px-4 py-3 last:border-b-0 lg:grid-cols-[1.1fr_0.8fr_0.8fr_1fr_0.7fr_auto_auto] lg:items-center dark:border-slate-700"
                                >
                                    <label
                                        ><span class="lg:sr-only">Ciclo</span
                                        ><select v-model="tier.billing_cycle">
                                            <option value="monthly">
                                                Mensual
                                            </option>
                                            <option value="yearly">
                                                Anual
                                            </option>
                                        </select></label
                                    ><label
                                        ><span class="lg:sr-only">Desde</span
                                        ><input
                                            v-model.number="tier.min_quantity"
                                            type="number"
                                            min="1" /></label
                                    ><label
                                        ><span class="lg:sr-only">Hasta</span
                                        ><input
                                            v-model.number="tier.max_quantity"
                                            type="number"
                                            min="1"
                                            placeholder="Sin límite" /></label
                                    ><label
                                        ><span class="lg:sr-only">Precio</span
                                        ><input
                                            v-model="tier.price"
                                            inputmode="decimal"
                                            placeholder="0.00" /></label
                                    ><label
                                        ><span class="lg:sr-only">Moneda</span
                                        ><input
                                            v-model="tier.currency"
                                            maxlength="3" /></label
                                    ><label class="check lg:w-24"
                                        ><input
                                            v-model="tier.active"
                                            type="checkbox"
                                        />Activo</label
                                    >
                                    <button
                                        type="button"
                                        class="inline-flex size-11 items-center justify-center justify-self-end rounded-xl text-slate-600 hover:bg-slate-100 hover:text-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300 dark:hover:bg-slate-800"
                                        :aria-label="`Quitar el rango ${tierIndex + 1}`"
                                        @click="
                                            removePricingTier(row, tierIndex)
                                        "
                                    >
                                        <Trash2
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                            </div>
                            <p
                                v-else
                                class="rounded-xl border border-dashed border-slate-300 px-4 py-3 text-sm leading-6 text-slate-700 dark:border-slate-700 dark:text-slate-300"
                            >
                                Sin rangos. Esta opción no podrá activarse
                                hasta tener un rango válido para la cantidad
                                de usuarios del cliente.
                            </p>
                        </div>

                        <!-- Consumo -->
                        <div
                            v-if="row.billing_model === 'usage'"
                            class="grid items-end gap-4 md:grid-cols-3"
                        >
                            <label
                                >Unidad<input
                                    v-model="row.unit_name"
                                    placeholder="documento" /></label
                            ><label
                                >Incluidos<input
                                    v-model="row.included_units"
                                    inputmode="numeric"
                                    placeholder="0" /></label
                            ><label
                                >Precio excedente<input
                                    v-model="row.overage_unit_price"
                                    inputmode="decimal"
                                    placeholder="0.0000"
                            /></label>
                        </div>

                        <!-- Bundle -->
                        <div
                            class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-950"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div>
                                    <p
                                        class="text-base font-semibold text-slate-950 dark:text-white"
                                    >
                                        Bundle comercial
                                    </p>
                                    <p class="hint">
                                        Varios servicios que se venden juntos
                                        con descuento.
                                        {{ bundleSummary(row) }}.
                                    </p>
                                </div>
                                <label class="check"
                                    ><input
                                        type="checkbox"
                                        :checked="row.bundle.enabled"
                                        @change="toggleBundleEnabled(row)"
                                    />Vender como bundle</label
                                >
                            </div>

                            <template v-if="row.bundle.enabled">
                                <div class="space-y-3">
                                    <div
                                        class="flex flex-wrap items-end justify-between gap-3"
                                    >
                                        <div>
                                            <p class="group-label">
                                                Componentes
                                            </p>
                                            <p class="hint">
                                                Una regla activa necesita al
                                                menos 2 componentes
                                                obligatorios.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            :class="panelButton.secondary"
                                            @click="addBundleItem(row)"
                                        >
                                            + Componente
                                        </button>
                                    </div>

                                    <div
                                        v-for="(item, itemIndex) in row.bundle
                                            .items"
                                        :key="`bundle-item-${row.id}-${itemIndex}`"
                                        class="flex flex-wrap items-end gap-3"
                                    >
                                        <label class="min-w-0 flex-1 basis-56"
                                            ><span class="sr-only"
                                                >Servicio del componente
                                                {{ itemIndex + 1 }}</span
                                            ><select
                                                v-model.number="item.service_id"
                                            >
                                                <option
                                                    v-for="candidate in availableBundleCandidates(
                                                        row,
                                                        itemIndex,
                                                    )"
                                                    :key="candidate.id"
                                                    :value="candidate.id"
                                                >
                                                    {{ candidate.title }} ·
                                                    {{ candidate.currency
                                                    }}{{
                                                        candidate.active
                                                            ? ''
                                                            : ' · inactivo'
                                                    }}
                                                </option>
                                            </select></label
                                        ><label class="check"
                                            ><input
                                                v-model="item.required"
                                                type="checkbox"
                                            />Obligatorio</label
                                        >
                                        <button
                                            type="button"
                                            class="inline-flex size-11 items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 hover:text-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-300 dark:hover:bg-slate-800"
                                            :aria-label="`Quitar el componente ${itemIndex + 1}`"
                                            @click="
                                                removeBundleItem(row, itemIndex)
                                            "
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <p
                                        v-if="!row.bundle.items.length"
                                        class="hint"
                                    >
                                        Sin componentes configurados.
                                    </p>
                                </div>

                                <div
                                    class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700"
                                >
                                    <div
                                        class="flex flex-wrap items-end justify-between gap-3"
                                    >
                                        <div>
                                            <p class="group-label">
                                                Reglas comerciales
                                            </p>
                                            <p class="hint">
                                                Se aplica una sola regla, la de
                                                mayor prioridad. No se
                                                acumulan.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            :class="panelButton.secondary"
                                            @click="addBundleRule(row)"
                                        >
                                            + Regla
                                        </button>
                                    </div>

                                    <div
                                        v-for="(rule, ruleIndex) in row.bundle
                                            .rules"
                                        :key="`bundle-rule-${row.id}-${rule.id ?? ruleIndex}`"
                                        class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700"
                                    >
                                        <div class="grid gap-4 md:grid-cols-2">
                                            <label
                                                >Código<input
                                                    v-model="rule.code"
                                                    placeholder="BUNDLE-CRM-DIGITAL" /></label
                                            ><label
                                                >Nombre comercial<input
                                                    v-model="rule.name"
                                                    placeholder="Nombre comercial"
                                            /></label>
                                        </div>
                                        <div
                                            class="grid grid-cols-2 items-end gap-4 md:grid-cols-4"
                                        >
                                            <label
                                                >Tipo de descuento<select
                                                    v-model="rule.discount_type"
                                                    @change="
                                                        normalizeBundleRuleCurrency(
                                                            row,
                                                            rule,
                                                        )
                                                    "
                                                >
                                                    <option value="percentage">
                                                        Porcentaje
                                                    </option>
                                                    <option
                                                        value="fixed_amount"
                                                    >
                                                        Monto fijo
                                                    </option>
                                                </select></label
                                            ><label
                                                >Valor<input
                                                    v-model="rule.discount_value"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    placeholder="10" /></label
                                            ><label
                                                >Moneda<input
                                                    v-model="rule.currency"
                                                    maxlength="3"
                                                    :disabled="
                                                        rule.discount_type ===
                                                        'percentage'
                                                    "
                                                    :placeholder="
                                                        rule.discount_type ===
                                                        'percentage'
                                                            ? 'No aplica'
                                                            : row.currency
                                                    " /></label
                                            ><label
                                                >Prioridad<input
                                                    v-model="rule.priority"
                                                    type="number"
                                                    step="1"
                                                    placeholder="0"
                                            /></label>
                                        </div>
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-3"
                                        >
                                            <label class="check"
                                                ><input
                                                    v-model="rule.active"
                                                    type="checkbox"
                                                />Regla activa</label
                                            >
                                            <button
                                                type="button"
                                                :class="panelButton.secondary"
                                                @click="
                                                    removeBundleRule(
                                                        row,
                                                        ruleIndex,
                                                    )
                                                "
                                            >
                                                <Trash2
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                                Quitar regla
                                            </button>
                                        </div>
                                    </div>
                                    <p
                                        v-if="!row.bundle.rules.length"
                                        class="hint"
                                    >
                                        Sin reglas. Puedes guardar la
                                        composición y agregar las reglas
                                        después.
                                    </p>
                                </div>
                            </template>
                        </div>

                        <p
                            v-if="rowErrors[row.id]"
                            role="alert"
                            class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[15px] leading-6 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100"
                        >
                            <CircleAlert
                                class="mt-0.5 size-5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ rowErrors[row.id] }}
                        </p>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                :class="panelButton.dark"
                                :disabled="busyIds.has(row.id)"
                                @click="saveRow(row)"
                            >
                                {{
                                    busyIds.has(row.id)
                                        ? 'Guardando…'
                                        : 'Guardar'
                                }}
                            </button>
                            <button
                                type="button"
                                :class="panelButton.secondary"
                                :disabled="
                                    busyIds.has(row.id) || !isDirty(row)
                                "
                                @click="resetRow(row.id)"
                            >
                                Deshacer cambios
                            </button>
                            <button
                                type="button"
                                :class="[panelButton.secondary, 'sm:ml-auto']"
                                :disabled="busyIds.has(row.id)"
                                @click="toggleActive(row)"
                            >
                                {{ row.active ? 'Desactivar' : 'Activar' }}
                            </button>
                        </div>
                    </EditCard>
                </div>

                <p
                    v-if="isLoading"
                    class="hint"
                    role="status"
                    aria-live="polite"
                >
                    Guardando…
                </p>
            </div>
        </PortalPage>
    </AppLayout>
</template>
