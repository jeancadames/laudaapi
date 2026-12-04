<script setup lang="ts">
/**
 * Ficha de una aplicación del catálogo (portal del cliente): qué es, sus
 * planes y el paso a contratarla. Si la empresa ya la tiene, lo dice y no
 * ofrece contratar. «Continuar al pago» prepara la factura; la aplicación
 * se activa cuando ese pago se confirma.
 */
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, LayoutGrid } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

type BillingCycle = 'monthly' | 'yearly';

type BillingOption = {
    cycle: BillingCycle;
    label: string;
    available: boolean;
    amount_due: number | null;
    currency: string | null;
    billing_model?: string | null;
    quantity?: number | null;
    unit_price?: number | null;
    service_plan_id: number;
    reason?: string | null;
};

type Plan = {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    currency: string;
    billing_model: string;
    features: Record<string, boolean>;
    limits: Record<string, number | null>;
    is_featured: boolean;
    is_free: boolean;
    activation_available: boolean;
    activation_reason?: string | null;
    billing_options: Record<BillingCycle, BillingOption>;
};

type ActiveEntitlement = {
    subscription_item_id: number;
    status: string;
    service_plan_id: number | null;
    service_plan_name?: string | null;
    billing_cycle?: string | null;
};

const props = defineProps<{
    company: {
        id: number;
        name: string;
        currency: string;
    };
    service: {
        id: number;
        service_key: string;
        slug: string;
        title: string;
        short_description?: string | null;
        description?: string | null;
        billable: boolean;
        active: boolean;
    };
    plans: Plan[];
    active_entitlement: ActiveEntitlement | null;
    store: {
        starter_activation_deferred: boolean;
        plan_change_deferred: boolean;
        checkout_requires_activation_request: boolean;
    };
}>();

const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Mis aplicaciones', href: '/app/control#app-store' },
    {
        title: props.service.title,
        href: `/subscriber/apps/${props.service.service_key}`,
    },
];

const selectedPlanId = ref<number>(
    props.plans.find((plan) => plan.is_featured)?.id ??
        props.plans.find((plan) => !plan.is_free)?.id ??
        props.plans[0]?.id ??
        0,
);

const billingCycle = ref<BillingCycle>('monthly');
const processing = ref(false);
const localError = ref<string | null>(null);

/**
 * Los avisos del servidor traen códigos internos y el detalle del fallo;
 * aquí solo se dice qué pasó y qué hacer.
 */
const plainFailure = (message: string): string => {
    if (/ya está activ/i.test(message))
        return `${props.service.title} ya está activa para tu empresa.`;
    if (/gratis/i.test(message))
        return 'El plan gratis todavía no se puede activar.';
    if (/no está disponible/i.test(message))
        return 'Ese plan ya no está disponible. Elige otro.';

    return 'No se pudo preparar la factura. Inténtalo otra vez; si sigue igual, escríbenos por Ayuda.';
};

const flashError = computed(
    () => (page.props.flash as { error?: unknown } | undefined)?.error ?? null,
);

watch(
    flashError,
    (value) => {
        if (value) localError.value = plainFailure(String(value));
    },
    { immediate: true },
);

const selectedPlan = computed<Plan | null>(
    () =>
        props.plans.find(
            (plan) => Number(plan.id) === Number(selectedPlanId.value),
        ) ?? null,
);

const availableCycles = computed<BillingCycle[]>(() => {
    if (!selectedPlan.value) return [];

    return (['monthly', 'yearly'] as BillingCycle[]).filter((cycle) =>
        Boolean(selectedPlan.value?.billing_options?.[cycle]?.available),
    );
});

watch(
    selectedPlan,
    () => {
        if (
            availableCycles.value.length > 0 &&
            !availableCycles.value.includes(billingCycle.value)
        ) {
            billingCycle.value = availableCycles.value[0];
        }
    },
    { immediate: true },
);

const selectedOption = computed<BillingOption | null>(
    () => selectedPlan.value?.billing_options?.[billingCycle.value] ?? null,
);

const hasActiveEntitlement = computed(() => props.active_entitlement !== null);

/** Un plan se puede elegir si la empresa aún no tiene la aplicación y el plan ya se vende. */
const canChoose = (plan: Plan) =>
    !hasActiveEntitlement.value && !plan.is_free && plan.activation_available;

const canCheckout = computed(() => {
    if (processing.value) return false;
    if (hasActiveEntitlement.value) return false;
    if (!selectedPlan.value) return false;
    if (selectedPlan.value.is_free) return false;
    if (!selectedPlan.value.activation_available) return false;

    return Boolean(selectedOption.value?.available);
});

const cycleName = (cycle: string | null | undefined) =>
    cycle === 'yearly' ? 'anual' : 'mensual';

const limitLabel = (key: string, value: number | null) => {
    const labels: Record<string, string> = {
        branches: 'Sucursales',
        users: 'Usuarios',
        products: 'Productos',
        warehouses: 'Almacenes',
        ecfs: 'e-CF / mes',
        webhooks: 'Webhooks',
        api_requests: 'API requests / mes',
        companies: 'Empresas / tenants',
        purchases: 'Compras / mes',
        leads: 'Leads',
        accounts: 'Cuentas sociales',
        social_accounts: 'Cuentas sociales',
        posts: 'Publicaciones / mes',
        posts_per_month: 'Publicaciones / mes',
    };

    const amount =
        value === null || value === undefined
            ? 'Sin límite'
            : Number(value).toLocaleString('es-DO');

    return `${labels[key] ?? key.replaceAll('_', ' ')}: ${amount}`;
};

const featureLabel = (key: string) => {
    const labels: Record<string, string> = {
        basic: 'Herramientas esenciales',
        analytics: 'Analítica',
        scheduling: 'Programación',
        ai: 'Asistencia con IA',
        approval_workflows: 'Flujos de aprobación',
        advanced_analytics: 'Analítica avanzada',
    };

    return labels[key] ?? key.replaceAll('_', ' ');
};

/** Lo que incluye un plan: primero sus cantidades, después sus funciones. */
const included = (plan: Plan): string[] => [
    ...Object.entries(plan.limits ?? {}).map(([key, value]) =>
        limitLabel(key, value),
    ),
    ...Object.entries(plan.features ?? {})
        .filter(([, enabled]) => Boolean(enabled))
        .map(([key]) => featureLabel(key)),
];

const selectPlan = (plan: Plan) => {
    selectedPlanId.value = plan.id;
    localError.value = null;
};

const checkout = () => {
    if (!canCheckout.value || !selectedPlan.value) return;

    processing.value = true;
    localError.value = null;

    router.post(
        `/subscriber/apps/${props.service.service_key}/checkout`,
        {
            service_plan_id: selectedPlan.value.id,
            billing_cycle: billingCycle.value,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                localError.value = plainFailure(
                    String(Object.values(errors)[0] ?? ''),
                );
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head :title="service.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :title="service.title"
            :eyebrow="company.name"
            :description="
                service.short_description || service.description || null
            "
            :back="{
                href: '/app/control#app-store',
                label: 'Mis aplicaciones',
            }"
        >
            <section
                v-if="active_entitlement"
                aria-labelledby="app-active-title"
                :class="[
                    panelCard,
                    'flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between',
                ]"
            >
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <h2
                            id="app-active-title"
                            class="text-lg font-bold text-slate-950 dark:text-white"
                        >
                            Tu empresa ya tiene {{ service.title }}
                        </h2>
                        <StatusPill
                            :tone="
                                active_entitlement.status === 'trialing'
                                    ? 'info'
                                    : 'good'
                            "
                        >
                            {{
                                active_entitlement.status === 'trialing'
                                    ? 'En prueba'
                                    : 'Activa'
                            }}
                        </StatusPill>
                    </div>
                    <p
                        class="mt-1 text-[15px] leading-6 text-slate-600 dark:text-slate-400"
                    >
                        <template v-if="active_entitlement.service_plan_name">
                            Plan {{ active_entitlement.service_plan_name
                            }}<template v-if="active_entitlement.billing_cycle"
                                >, con pago
                                {{
                                    cycleName(active_entitlement.billing_cycle)
                                }}</template
                            >.
                        </template>
                        <template v-if="store.plan_change_deferred">
                            Por ahora el plan no se puede cambiar desde aquí.
                        </template>
                    </p>
                </div>
                <Link
                    href="/app/control"
                    :class="[panelButton.dark, 'shrink-0']"
                >
                    Ir a Mis aplicaciones
                </Link>
            </section>

            <section
                v-if="plans.length"
                aria-labelledby="plans-title"
                class="space-y-4"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
                >
                    <h2
                        id="plans-title"
                        class="text-xl font-bold text-slate-950 dark:text-white"
                    >
                        Seleccione cómo quiere usar {{ service.title }}
                    </h2>

                    <div
                        v-if="
                            !hasActiveEntitlement && availableCycles.length > 0
                        "
                        role="group"
                        aria-label="Cada cuánto se paga"
                        class="inline-flex w-fit shrink-0 rounded-xl border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                    >
                        <button
                            v-if="availableCycles.includes('monthly')"
                            type="button"
                            :aria-pressed="billingCycle === 'monthly'"
                            class="min-h-11 rounded-lg px-4 text-[15px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 dark:focus-visible:outline-white"
                            :class="
                                billingCycle === 'monthly'
                                    ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950'
                                    : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10'
                            "
                            @click="billingCycle = 'monthly'"
                        >
                            Pago mensual
                        </button>
                        <button
                            v-if="availableCycles.includes('yearly')"
                            type="button"
                            :aria-pressed="billingCycle === 'yearly'"
                            class="min-h-11 rounded-lg px-4 text-[15px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 dark:focus-visible:outline-white"
                            :class="
                                billingCycle === 'yearly'
                                    ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950'
                                    : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10'
                            "
                            @click="billingCycle = 'yearly'"
                        >
                            Pago anual
                        </button>
                    </div>
                </div>

                <ul class="grid items-start gap-4 lg:grid-cols-3">
                    <li v-for="plan in plans" :key="plan.id">
                        <component
                            :is="canChoose(plan) ? 'button' : 'div'"
                            :type="canChoose(plan) ? 'button' : undefined"
                            :aria-pressed="
                                canChoose(plan)
                                    ? selectedPlanId === plan.id
                                    : undefined
                            "
                            :data-plan="plan.code"
                            class="flex w-full flex-col rounded-2xl border bg-white p-5 text-left transition-colors dark:bg-slate-950"
                            :class="
                                canChoose(plan) && selectedPlanId === plan.id
                                    ? 'border-slate-950 ring-2 ring-slate-950 dark:border-white dark:ring-white'
                                    : canChoose(plan)
                                      ? 'border-slate-300 hover:border-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-950 dark:border-slate-700 dark:focus-visible:outline-white'
                                      : 'border-slate-200/80 dark:border-slate-800'
                            "
                            @click="canChoose(plan) && selectPlan(plan)"
                        >
                            <span class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-lg font-bold text-slate-950 dark:text-white"
                                >
                                    {{ plan.name }}
                                </span>
                                <StatusPill
                                    v-if="
                                        active_entitlement?.service_plan_id ===
                                        plan.id
                                    "
                                    tone="good"
                                >
                                    Tu plan
                                </StatusPill>
                                <StatusPill
                                    v-else-if="plan.is_featured"
                                    tone="info"
                                >
                                    Recomendado
                                </StatusPill>
                            </span>
                            <span
                                v-if="plan.description"
                                class="mt-1 block text-[15px] leading-6 text-slate-600 dark:text-slate-400"
                            >
                                {{ plan.description }}
                            </span>

                            <span class="mt-4 block">
                                <template v-if="plan.is_free">
                                    <span
                                        class="block text-2xl font-bold text-slate-950 dark:text-white"
                                    >
                                        Gratis
                                    </span>
                                    <span
                                        class="block text-sm leading-6 text-slate-600 dark:text-slate-400"
                                    >
                                        {{
                                            plan.activation_reason ||
                                            'Starter gratis · Próximamente'
                                        }}
                                    </span>
                                </template>
                                <template
                                    v-else-if="
                                        plan.billing_options[billingCycle]
                                            ?.available
                                    "
                                >
                                    <span
                                        class="block text-2xl font-bold text-slate-950 tabular-nums dark:text-white"
                                    >
                                        {{
                                            formatMoney(
                                                plan.billing_options[
                                                    billingCycle
                                                ].amount_due,
                                                plan.billing_options[
                                                    billingCycle
                                                ].currency || plan.currency,
                                            )
                                        }}
                                    </span>
                                    <span
                                        class="block text-sm leading-6 text-slate-600 dark:text-slate-400"
                                    >
                                        {{
                                            billingCycle === 'yearly'
                                                ? 'al año'
                                                : 'al mes'
                                        }}
                                    </span>
                                </template>
                                <template v-else>
                                    <span
                                        class="block text-lg font-bold text-slate-950 dark:text-white"
                                    >
                                        No disponible
                                    </span>
                                    <span
                                        class="block text-sm leading-6 text-slate-600 dark:text-slate-400"
                                    >
                                        Este plan no se puede contratar con pago
                                        {{ cycleName(billingCycle) }}.
                                    </span>
                                </template>
                            </span>

                            <span
                                v-if="included(plan).length"
                                class="mt-4 block border-t border-slate-200/80 pt-4 dark:border-slate-800"
                            >
                                <span
                                    v-for="item in included(plan)"
                                    :key="item"
                                    class="flex items-start gap-2 py-0.5 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                                >
                                    <Check
                                        class="mt-1 size-4 shrink-0 text-emerald-700 dark:text-emerald-300"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item }}</span>
                                </span>
                            </span>

                            <span
                                v-if="canChoose(plan)"
                                class="mt-5 flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-[15px] font-semibold"
                                :class="
                                    selectedPlanId === plan.id
                                        ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950'
                                        : 'border border-slate-300 text-slate-900 dark:border-slate-700 dark:text-slate-100'
                                "
                            >
                                <Check
                                    v-if="selectedPlanId === plan.id"
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                {{
                                    selectedPlanId === plan.id
                                        ? 'Elegido'
                                        : 'Elegir este plan'
                                }}
                            </span>
                        </component>
                    </li>
                </ul>
            </section>

            <EmptyState
                v-else-if="!active_entitlement"
                :icon="LayoutGrid"
                :title="`${service.title} todavía no tiene planes para contratar`"
                text="Cuando los haya, aparecerán aquí con su precio."
            >
                <Link href="/app/control" :class="panelButton.secondary">
                    Volver a Mis aplicaciones
                </Link>
            </EmptyState>

            <section
                v-if="!hasActiveEntitlement && plans.length"
                aria-labelledby="order-title"
                :class="[panelCard, 'space-y-4 px-5 py-5']"
            >
                <div>
                    <h2
                        id="order-title"
                        class="text-lg font-bold text-slate-950 dark:text-white"
                    >
                        Tu elección
                    </h2>
                    <p
                        v-if="selectedPlan"
                        class="mt-1 text-[15px] leading-6 text-slate-700 dark:text-slate-300"
                    >
                        Plan {{ selectedPlan.name }}
                        <template v-if="selectedOption?.available">
                            ·
                            <span
                                class="font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{
                                    formatMoney(
                                        selectedOption.amount_due,
                                        selectedOption.currency ||
                                            selectedPlan.currency,
                                    )
                                }}
                            </span>
                            {{
                                billingCycle === 'yearly' ? 'al año' : 'al mes'
                            }}
                        </template>
                    </p>
                    <p
                        class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-400"
                    >
                        Al continuar se prepara la factura. {{ service.title }}
                        se activa cuando se confirma el pago.
                    </p>
                </div>

                <p
                    v-if="localError"
                    role="alert"
                    class="rounded-xl bg-red-50 px-4 py-3 text-[15px] leading-6 font-medium text-red-800 dark:bg-red-950/40 dark:text-red-200"
                >
                    {{ localError }}
                </p>

                <button
                    type="button"
                    :class="[panelButton.primary, 'w-full sm:w-auto']"
                    :disabled="!canCheckout"
                    @click="checkout"
                >
                    <template v-if="processing">Preparando…</template>
                    <template v-else-if="selectedPlan?.is_free">
                        Starter gratis · Próximamente
                    </template>
                    <template v-else>Continuar al pago</template>
                </button>
            </section>
        </PortalPage>
    </AppLayout>
</template>
