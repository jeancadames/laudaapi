<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { LayoutGrid } from 'lucide-vue-next'
import { computed, ref } from 'vue'
import DataList from '@/components/panel/DataList.vue'
import DataRow from '@/components/panel/DataRow.vue'
import EmptyState from '@/components/panel/EmptyState.vue'
import FilterPills from '@/components/panel/FilterPills.vue'
import StatusPill from '@/components/panel/StatusPill.vue'
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui'
import { portalButton } from '@/components/portal/buttons'
import PortalPage from '@/components/portal/PortalPage.vue'
import PortalSection from '@/components/portal/PortalSection.vue'
import { useToast } from '@/components/ui/toast/use-toast'
import AppLayout from '@/layouts/AppLayout.vue'
import { formatDay } from '@/lib/portalFormat'
import type { BreadcrumbItem } from '@/types'

const { toast } = useToast()

type ActiveService = {
    business_managed?: boolean
    subscription_item_id?: number
    subscription_itemId?: number
    subscription_item?: { id?: number } | null

    service_id?: number
    id?: number

    status?: string
    title: string
    short_description?: string | null
    category?: { title?: string | null } | null
}

type RequestedService = {
    service_id: number
    status?: string
    title: string
    short_description?: string | null
    category?: { title?: string | null } | null
    billable?: boolean | null
}

const props = defineProps<{
    company: { id: number; name: string; currency: string; timezone: string }
    activation_request: null | { id: number; status: string }
    subscription: null | {
        id: number
        status: string
        billing_cycle: string
        currency: string
        trial_ends_at_human?: string | null
        period_end_human?: string | null
    }

    categories: { title: string; url: string }[]
    activation_url: string | null
    active_services: Array<ActiveService>
    requested_services: Array<RequestedService>
}>()

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Mis servicios', href: '/subscriber/services/my' },
]

// -------------------------
// helpers
// -------------------------
function normStatus(s: any) {
    return String(s ?? '').toLowerCase().trim()
}

function asNumber(v: any): number {
    const n = Number(v)
    return Number.isFinite(n) ? n : NaN
}

function text(s: any) {
    return String(s ?? '').toLowerCase()
}

function getSubscriptionItemId(s: any): number {
    const raw = s?.subscription_item_id ?? s?.subscription_itemId ?? s?.subscription_item?.id
    return asNumber(raw)
}

function isCancelableActiveStatus(status: any) {
    const st = normStatus(status)
    return st === 'active' || st === 'trialing' || st === 'trial'
}

/** Verde = se puede usar · ámbar = falta algo · azul = pedida · gris = terminada. */
function statusTone(status: any): PanelTone {
    const s = normStatus(status)
    if (s === 'active') return 'good'
    if (s === 'trialing' || s === 'trial' || s === 'pending_payment' || s === 'business_review') return 'waiting'
    if (s === 'pending') return 'info'
    return 'neutral'
}

function label(status: any) {
    const s = normStatus(status)
    if (s === 'trialing' || s === 'trial') return 'En prueba'
    if (s === 'active') return 'Activa'
    if (s === 'pending') return 'Solicitada'
    if (s === 'pending_payment') return 'Pendiente de pago'
    if (s === 'cancelled') return 'Cancelada'
    if (s === 'business_review') return 'Por revisar'
    return 'Sin estado'
}

const activeServiceIds = computed(() => {
    const ids = new Set<number>()
    for (const s of props.active_services ?? []) {
        const id = asNumber((s as any).service_id)
        if (Number.isFinite(id)) ids.add(id)
    }
    return ids
})

function isAlreadyActive(serviceId: any) {
    const id = asNumber(serviceId)
    return Number.isFinite(id) && activeServiceIds.value.has(id)
}

const activeCount = computed(() => props.active_services?.length ?? 0)

// -------------------------
// Flash toasts
// -------------------------
// -------------------------
// Rules: activation (solo pending)
// -------------------------
function canActivatePending(r: RequestedService) {
    if (!props.activation_request) return false

    const st = normStatus(r?.status)
    if (st !== 'pending') return false

    const serviceId = asNumber(r?.service_id)
    if (!Number.isFinite(serviceId)) return false
    if (activeServiceIds.value.has(serviceId)) return false

    return true
}

function pendingDisabledReason(r: RequestedService): string | null {
    if (!props.activation_request) return 'Primero activa tu cuenta.'
    const st = normStatus(r?.status)
    if (st !== 'pending') return `Estado: ${label(r?.status)}.`
    if (isAlreadyActive(r.service_id)) return 'Ya está activa.'
    return null
}

// -------------------------
// Rules: cancel
// -------------------------
function canCancelActive(s: ActiveService) {
    if (s.business_managed) return false
    if (!isCancelableActiveStatus(s?.status)) return false
    const itemId = getSubscriptionItemId(s)
    return Number.isFinite(itemId) && itemId > 0
}

function cancelDisabledReason(s: ActiveService): string | null {
    if (s.business_managed) return 'Viene con tu paquete. Para quitarla hay que revisar el contrato.'
    if (!isCancelableActiveStatus(s?.status)) {
        return 'No se puede cancelar en este momento.'
    }
    const itemId = getSubscriptionItemId(s)
    if (!Number.isFinite(itemId) || itemId <= 0) {
        return 'No se puede cancelar desde aquí. Escríbenos a soporte.'
    }
    return null
}

// -------------------------
// Actions
// -------------------------
type BillingCycle = 'monthly' | 'yearly'

type BillingOption = {
    cycle: BillingCycle
    label: string
    available: boolean
    amount_due?: number | null
    currency?: string | null
    billing_model?: string | null
    quantity?: number | null
    unit_price?: number | null
    tier_id?: number | null
    tier_min_quantity?: number | null
    tier_max_quantity?: number | null
    service_plan_id?: number | null
    subscription_locked?: boolean
    active_subscription_id?: number | null
    reason?: string | null
}

type CommercialPlan = {
    id: number
    code: string
    name: string
    description?: string | null
    currency: string
    billing_model: string
    features?: Record<string, boolean>
    limits?: Record<string, number | null>
    is_featured?: boolean
    is_free?: boolean
    activation_available?: boolean
    activation_reason?: string | null
    billing_options?: Partial<Record<BillingCycle, BillingOption>>
}

const billingCycleByService =
    ref<Record<number, BillingCycle>>({})

const planByService =
    ref<Record<number, number>>({})

function commercialPlans(r: any): CommercialPlan[] {
    return Array.isArray(r?.commercial_plans)
        ? r.commercial_plans
        : []
}

function hasCommercialPlans(r: any): boolean {
    return commercialPlans(r).length > 0
}

function selectedPlan(r: any): CommercialPlan | null {
    const plans = commercialPlans(r)

    if (plans.length === 0) return null

    const serviceId = Number(r?.service_id)
    const explicit =
        Number.isFinite(serviceId)
            ? planByService.value[serviceId]
            : undefined

    if (explicit) {
        const found = plans.find(
            (plan) =>
                Number(plan.id) === Number(explicit),
        )

        if (found) return found
    }

    return (
        plans.find((plan) => plan.is_featured)
        ?? plans.find((plan) => !plan.is_free)
        ?? plans[0]
        ?? null
    )
}

function selectedPlanId(r: any): number | null {
    const plan = selectedPlan(r)

    return plan
        ? Number(plan.id)
        : null
}

function setSelectedPlan(
    r: any,
    planId: number,
) {
    const serviceId = Number(r?.service_id)

    if (!Number.isFinite(serviceId)) return

    const plan = commercialPlans(r).find(
        (candidate) =>
            Number(candidate.id) === Number(planId),
    )

    if (!plan) return

    planByService.value = {
        ...planByService.value,
        [serviceId]: Number(plan.id),
    }

    const next = {
        ...billingCycleByService.value,
    }

    delete next[serviceId]

    billingCycleByService.value = next
}

function billingOptions(r: any): BillingOption[] {
    const plan = selectedPlan(r)

    const raw =
        plan?.billing_options
        ?? r?.billing_options
        ?? {}

    return [raw.monthly, raw.yearly].filter(
        (option): option is BillingOption => !!option,
    )
}

function billingOption(
    r: any,
    cycle: BillingCycle,
): BillingOption | null {
    return (
        billingOptions(r).find(
            (option) => option.cycle === cycle,
        ) ?? null
    )
}

function selectedBillingCycle(
    r: any,
): BillingCycle | null {
    const serviceId = Number(r?.service_id)

    if (!Number.isFinite(serviceId)) return null

    const explicit =
        billingCycleByService.value[serviceId]

    if (
        explicit
        && billingOption(r, explicit)?.available
    ) {
        return explicit
    }

    /*
     * ServicePlan => ciclo por SubscriptionItem.
     * No hereda el lock legacy de Subscription.
     */
    if (hasCommercialPlans(r)) {
        if (billingOption(r, 'monthly')?.available) {
            return 'monthly'
        }

        if (billingOption(r, 'yearly')?.available) {
            return 'yearly'
        }

        return null
    }

    const currentCycle =
        String(
            props.subscription?.status ?? '',
        ).toLowerCase() === 'active'
            ? String(
                  props.subscription?.billing_cycle ?? '',
              ).toLowerCase()
            : ''

    if (
        (
            currentCycle === 'monthly'
            || currentCycle === 'yearly'
        )
        && billingOption(
            r,
            currentCycle as BillingCycle,
        )?.available
    ) {
        return currentCycle as BillingCycle
    }

    if (billingOption(r, 'monthly')?.available) {
        return 'monthly'
    }

    if (billingOption(r, 'yearly')?.available) {
        return 'yearly'
    }

    return null
}

function setBillingCycle(
    r: any,
    cycle: BillingCycle,
) {
    const option = billingOption(r, cycle)

    if (!option?.available) return

    const serviceId = Number(r?.service_id)

    if (!Number.isFinite(serviceId)) return

    billingCycleByService.value = {
        ...billingCycleByService.value,
        [serviceId]: cycle,
    }
}

function billingCycleLabel(
    cycle: BillingCycle,
): string {
    return cycle === 'yearly'
        ? 'Anual'
        : 'Mensual'
}

function formatBillingAmount(
    option: BillingOption,
): string {
    const amount = Number(
        option.amount_due ?? 0,
    )

    const currency =
        String(
            option.currency ?? 'DOP',
        ).toUpperCase()

    if (!Number.isFinite(amount)) return '—'
    if (amount === 0) return 'Gratis'

    try {
        return new Intl.NumberFormat(
            'es-DO',
            {
                style: 'currency',
                currency,
                maximumFractionDigits: 2,
            },
        ).format(amount)
    } catch {
        return `${amount.toFixed(2)} ${currency}`
    }
}

function planPriceSummary(
    plan: CommercialPlan,
): string {
    if (plan.is_free) return 'Gratis'

    const parts: string[] = []

    if (plan.billing_options?.monthly?.available) {
        parts.push(
            `${formatBillingAmount(
                plan.billing_options.monthly,
            )}/mes`,
        )
    }

    if (plan.billing_options?.yearly?.available) {
        parts.push(
            `${formatBillingAmount(
                plan.billing_options.yearly,
            )}/año`,
        )
    }

    return parts.length > 0
        ? parts.join(' · ')
        : 'Precio no disponible'
}

function selectedPlanIsFree(r: any): boolean {
    return Boolean(
        selectedPlan(r)?.is_free,
    )
}

function activationCtaLabel(r: any): string {
    if (selectedPlanIsFree(r)) {
        return 'Starter gratis · Próximamente'
    }

    if (hasCommercialPlans(r)) {
        return 'Continuar al pago'
    }

    /*
     * Compatibilidad UX legacy S10-C:
     * servicios sin ServicePlan conservan su CTA anterior.
     */
    return 'Solicitar activación'
}

function activateRequested(
    serviceId: number,
    billingCycle: BillingCycle | null,
    servicePlanId: number | null = null,
) {
    if (!props.activation_request) {
        toast({
            title: 'Requiere solicitud de activación',
            description:
                'Debes tener una solicitud antes de activar servicios.',
            variant: 'destructive',
        })

        return
    }

    if (!billingCycle) {
        toast({
            title: 'Selecciona un ciclo',
            description:
                'Elige un ciclo disponible antes de continuar.',
            variant: 'destructive',
        })

        return
    }

    router.post(
        '/subscriber/services/activate',
        {
            service_id: serviceId,
            service_plan_id: servicePlanId,
            mode: 'billed',
            billing_cycle: billingCycle,
        },
        {
            preserveScroll: true,
        },
    )
}

/** Aplicación cuya cancelación se está confirmando (la confirmación aparece en su tarjeta). */
const cancellingId = ref<number | null>(null)

function cancelSubscriptionItemByService(s: ActiveService) {
    const itemId = getSubscriptionItemId(s)

    if (Number.isFinite(itemId) && itemId > 0 && cancellingId.value !== itemId) {
        cancellingId.value = itemId
        return
    }
    cancellingId.value = null

    if (!Number.isFinite(itemId) || itemId <= 0) {
        toast({
            title: 'No se puede cancelar',
            description: 'No pudimos identificar esta aplicación. Escríbenos a soporte.',
            variant: 'destructive',
        })
        return
    }

    router.post('/subscriber/services/cancel', { subscription_item_id: itemId }, { preserveScroll: true })
}

// -------------------------
// Filters
// -------------------------
type FilterKey = 'all' | 'active' | 'pending' | 'pending_payment' | 'cancelled'
const filter = ref<FilterKey>('all')
const q = ref('')

function matchText(item: { title?: string; short_description?: string | null; category?: { title?: string | null } | null }) {
    const term = q.value.trim().toLowerCase()
    if (!term) return true
    const hay = [
        item.title,
        item.short_description,
        item.category?.title,
    ].map(text).join(' ')
    return hay.includes(term)
}

// Requested lists (raw)
const requestedPendingRaw = computed(() =>
    (props.requested_services ?? []).filter((r) => normStatus(r.status) === 'pending')
)
const requestedPendingPaymentRaw = computed(() =>
    (props.requested_services ?? []).filter((r) => normStatus(r.status) === 'pending_payment')
)
const requestedCancelledRaw = computed(() =>
    (props.requested_services ?? []).filter((r) => normStatus(r.status) === 'cancelled')
)

// Counts (raw)
const requestedPendingCount = computed(() => requestedPendingRaw.value.length)
const requestedPendingPaymentCount = computed(() => requestedPendingPaymentRaw.value.length)
const cancelledRequestedCount = computed(() => requestedCancelledRaw.value.length)

// Filtered lists
const activeFiltered = computed(() => (props.active_services ?? []).filter(matchText))
const requestedPending = computed(() => requestedPendingRaw.value.filter(matchText))
const requestedPendingPayment = computed(() => requestedPendingPaymentRaw.value.filter(matchText))
const requestedCancelled = computed(() => requestedCancelledRaw.value.filter(matchText))

// Which sections to show based on filter
const showActive = computed(() => filter.value === 'all' || filter.value === 'active')
const showPending = computed(() => filter.value === 'all' || filter.value === 'pending')
const showPendingPayment = computed(() => filter.value === 'all' || filter.value === 'pending_payment')
const showCancelled = computed(() => filter.value === 'all' || filter.value === 'cancelled')

const totalCount = computed(() => activeCount.value + (props.requested_services?.length ?? 0))

/** «Todas» y «Activas» siempre; los demás filtros solo si hay algo que mostrar. */
const filterOptions = computed(() => {
    const options: { value: FilterKey; label: string; count?: number }[] = [
        { value: 'all', label: 'Todas', count: totalCount.value },
        { value: 'active', label: 'Activas', count: activeCount.value },
    ]
    if (requestedPendingCount.value) options.push({ value: 'pending', label: 'Solicitadas', count: requestedPendingCount.value })
    if (requestedPendingPaymentCount.value) options.push({ value: 'pending_payment', label: 'Por pagar', count: requestedPendingPaymentCount.value })
    if (cancelledRequestedCount.value) options.push({ value: 'cancelled', label: 'Canceladas', count: cancelledRequestedCount.value })

    return options
})

/** Con un solo estado presente, las pastillas repetirían el mismo número dos veces. */
const hasSeveralStates = computed(() =>
    filterOptions.value.filter((option) => option.value !== 'all' && option.count).length > 1,
)

/** Una línea bajo el nombre: qué hace y a qué categoría pertenece. */
function detailLine(item: { short_description?: string | null; category?: { title?: string | null } | null }) {
    return [item.short_description, item.category?.title].filter(Boolean).join(' · ')
}

const nothingFound = computed(() =>
    totalCount.value > 0
    && (!showActive.value || activeFiltered.value.length === 0)
    && (!showPending.value || requestedPending.value.length === 0)
    && (!showPendingPayment.value || requestedPendingPayment.value.length === 0)
    && (!showCancelled.value || requestedCancelled.value.length === 0),
)
</script>

<template>

    <Head title="Mis Servicios" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Mis servicios"
            description="Las aplicaciones de tu suscripción y las que pediste activar."
        >
            <template v-if="props.activation_url" #actions>
                <Link :href="props.activation_url" :class="panelButton.secondary">Ver mi activación</Link>
            </template>

            <p
                v-if="!props.activation_request && activeCount === 0"
                role="status"
                class="rounded-2xl border border-amber-300 bg-amber-50 p-5 text-[15px] leading-6 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100"
            >
                Para activar aplicaciones, primero activa tu cuenta.
            </p>
            <p
                v-else-if="props.subscription?.trial_ends_at_human"
                class="text-[15px] text-slate-700 dark:text-slate-300"
            >
                Tu período de prueba termina el {{ formatDay(props.subscription.trial_ends_at_human) }}.
            </p>

            <div v-if="hasSeveralStates || totalCount > 6" class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <FilterPills v-if="hasSeveralStates" v-model="filter" label="Filtrar por estado" :options="filterOptions" />
                <label v-if="totalCount > 6" class="panel-form w-full lg:w-72">
                    <span class="sr-only">Buscar aplicación</span>
                    <input v-model="q" type="search" class="!mt-0" placeholder="Buscar aplicación" />
                </label>
            </div>

            <EmptyState
                v-if="totalCount === 0"
                :icon="LayoutGrid"
                title="Todavía no tienes aplicaciones"
                text="Cuando contrates o pidas activar una, aparecerá aquí."
            />
            <EmptyState
                v-else-if="nothingFound"
                :icon="LayoutGrid"
                title="No hay aplicaciones así"
                text="Prueba con otro estado o cambia la búsqueda."
            />

            <PortalSection
                v-if="showPending && requestedPending.length"
                heading-id="requested-title"
                title="Solicitadas"
                :count="requestedPending.length"
                description="Elige el plan y la forma de pago para activarlas."
            >
                <article
                    v-for="r in requestedPending"
                    :key="`r-p-${r.service_id}`"
                    :class="[panelCard, 'space-y-5 p-5 sm:p-6']"
                >
                    <header class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                        <div class="min-w-0">
                            <h3 class="text-lg leading-7 font-semibold break-words text-slate-950 dark:text-white">{{ r.title }}</h3>
                            <p v-if="detailLine(r)" class="mt-0.5 text-sm leading-6 text-slate-600 dark:text-slate-400">{{ detailLine(r) }}</p>
                        </div>
                        <StatusPill :tone="statusTone(r.status)">{{ label(r.status) }}</StatusPill>
                    </header>

                    <div v-if="hasCommercialPlans(r)">
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Plan</p>
                        <p class="text-sm leading-6 text-slate-600 dark:text-slate-400">Cada plan tiene su precio y sus límites.</p>

                        <div class="mt-2 grid gap-3 lg:grid-cols-3">
                            <button
                                v-for="plan in commercialPlans(r)"
                                :key="`${r.service_id}-plan-${plan.id}`"
                                type="button"
                                class="rounded-xl border p-4 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                                :class="
                                    selectedPlanId(r) === Number(plan.id)
                                        ? 'border-slate-950 bg-slate-50 ring-1 ring-slate-950 dark:border-white dark:bg-slate-900 dark:ring-white'
                                        : 'border-slate-300 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:hover:bg-slate-900'
                                "
                                :aria-pressed="selectedPlanId(r) === Number(plan.id)"
                                @click="setSelectedPlan(r, Number(plan.id))"
                            >
                                <span class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-base font-semibold text-slate-950 dark:text-white">{{ plan.name }}</span>
                                    <span
                                        v-if="plan.is_featured"
                                        class="rounded-full bg-slate-950 px-2.5 py-1 text-[13px] leading-none font-semibold text-white dark:bg-white dark:text-slate-950"
                                    >Recomendado</span>
                                </span>
                                <span v-if="plan.description" class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-400">{{ plan.description }}</span>
                                <span class="mt-2 block text-base font-bold text-slate-950 tabular-nums dark:text-white">{{ planPriceSummary(plan) }}</span>
                                <span
                                    v-if="plan.is_free && !plan.activation_available"
                                    class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-400"
                                >{{ plan.activation_reason }}</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Ciclo de facturación</p>
                        <p v-if="hasCommercialPlans(r)" class="text-sm leading-6 text-slate-600 dark:text-slate-400">
                            Ciclo independiente para esta solución
                        </p>
                        <p v-else-if="props.subscription?.status === 'active'" class="text-sm leading-6 text-slate-600 dark:text-slate-400">
                            Tu suscripción actual define el ciclo
                        </p>

                        <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:max-w-2xl">
                            <button
                                v-for="option in billingOptions(r)"
                                :key="`${r.service_id}-${option.cycle}`"
                                type="button"
                                class="rounded-xl border p-4 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 disabled:cursor-not-allowed disabled:opacity-60"
                                :class="
                                    selectedBillingCycle(r) === option.cycle
                                        ? 'border-slate-950 bg-slate-50 ring-1 ring-slate-950 dark:border-white dark:bg-slate-900 dark:ring-white'
                                        : 'border-slate-300 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:hover:bg-slate-900'
                                "
                                :disabled="!option.available"
                                :aria-pressed="selectedBillingCycle(r) === option.cycle"
                                @click="setBillingCycle(r, option.cycle)"
                            >
                                <span class="block text-base font-semibold text-slate-950 dark:text-white">{{ billingCycleLabel(option.cycle) }}</span>
                                <span v-if="option.available" class="mt-1 block text-base font-bold text-slate-950 tabular-nums dark:text-white">
                                    {{ formatBillingAmount(option) }}
                                </span>
                                <span
                                    v-if="option.available && Number(option.quantity ?? 0) > 1"
                                    class="mt-0.5 block text-sm text-slate-600 dark:text-slate-400"
                                >Cantidad: {{ option.quantity }}</span>
                                <span v-if="!option.available" class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-400">
                                    {{ option.reason || 'No disponible para este ciclo.' }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                        <button
                            type="button"
                            :disabled="
                                !canActivatePending(r)
                                || !selectedBillingCycle(r)
                                || selectedPlanIsFree(r)
                            "
                            :class="panelButton.primary"
                            @click="
                                activateRequested(
                                    Number(r.service_id),
                                    selectedBillingCycle(r),
                                    selectedPlanId(r),
                                )
                            "
                        >
                            {{ activationCtaLabel(r) }}
                        </button>
                        <p v-if="!canActivatePending(r)" class="text-sm leading-6 text-slate-600 dark:text-slate-400">
                            {{ pendingDisabledReason(r) }}
                        </p>
                    </div>
                </article>
            </PortalSection>

            <PortalSection
                v-if="showPendingPayment && requestedPendingPayment.length"
                heading-id="unpaid-title"
                title="Por pagar"
                :count="requestedPendingPayment.length"
                description="Se activan cuando se confirme el pago de su factura."
            >
                <template #aside>
                    <Link href="/subscriber/invoices" :class="panelButton.dark">Ver mis facturas</Link>
                </template>
                <DataList>
                    <DataRow v-for="r in requestedPendingPayment" :key="`r-pp-${r.service_id}`">
                        <template #title>{{ r.title }}</template>
                        <template v-if="detailLine(r)" #meta>{{ detailLine(r) }}</template>
                        <template #aside>
                            <StatusPill :tone="statusTone(r.status)">{{ label(r.status) }}</StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>

            <PortalSection
                v-if="showActive && activeFiltered.length"
                heading-id="active-title"
                title="Activas"
                :count="activeFiltered.length"
                description="Las aplicaciones que puedes usar ahora."
            >
                <ul :class="[panelCard, 'divide-y divide-slate-200/80 dark:divide-slate-800']">
                    <li
                        v-for="s in activeFiltered"
                        :key="`a-${getSubscriptionItemId(s) || s.service_id || s.id}`"
                        class="px-4 py-4 sm:px-5"
                    >
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                            <div class="min-w-0">
                                <h3 class="text-base leading-6 font-semibold break-words text-slate-950 dark:text-white">{{ s.title }}</h3>
                                <p v-if="detailLine(s)" class="mt-0.5 text-sm leading-6 break-words text-slate-600 dark:text-slate-400">{{ detailLine(s) }}</p>
                                <p v-if="!canCancelActive(s)" class="mt-0.5 text-sm leading-6 text-slate-600 dark:text-slate-400">
                                    {{ cancelDisabledReason(s) }}
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1.5">
                                <StatusPill :tone="statusTone(s.status)">{{ label(s.status) }}</StatusPill>
                                <button
                                    v-if="canCancelActive(s) && cancellingId !== getSubscriptionItemId(s)"
                                    type="button"
                                    :class="portalButton.link"
                                    @click="cancelSubscriptionItemByService(s)"
                                >
                                    Cancelar<span class="sr-only"> {{ s.title }}</span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="cancellingId === getSubscriptionItemId(s)"
                            role="alert"
                            class="mt-3 flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30"
                        >
                            <p class="text-[15px] leading-6 text-slate-900 dark:text-slate-100">¿Cancelar {{ s.title }}? Dejarás de poder usarla.</p>
                            <div class="flex flex-col gap-2 sm:shrink-0 sm:flex-row">
                                <button type="button" :class="panelButton.dark" @click="cancelSubscriptionItemByService(s)">Sí, cancelar</button>
                                <button type="button" :class="portalButton.link" @click="cancellingId = null">Mantenerla</button>
                            </div>
                        </div>
                    </li>
                </ul>
            </PortalSection>

            <PortalSection
                v-if="showCancelled && requestedCancelled.length"
                heading-id="cancelled-title"
                title="Canceladas"
                :count="requestedCancelled.length"
                description="Solicitudes que ya no siguen."
            >
                <DataList>
                    <DataRow v-for="r in requestedCancelled" :key="`r-c-${r.service_id}`">
                        <template #title>{{ r.title }}</template>
                        <template v-if="detailLine(r)" #meta>{{ detailLine(r) }}</template>
                        <template #aside>
                            <StatusPill :tone="statusTone(r.status)">{{ label(r.status) }}</StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>

            <PortalSection
                v-if="props.categories.length"
                heading-id="more-apps-title"
                title="Agregar más aplicaciones"
                description="Mira lo que puedes sumar en cada categoría."
            >
                <div class="flex flex-wrap gap-2">
                    <Link
                        v-for="category in props.categories"
                        :key="category.url"
                        :href="category.url"
                        :class="panelButton.secondary"
                    >{{ category.title }}</Link>
                </div>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
