<script setup lang="ts">
/**
 * Suscripciones (administración). Una fila por suscripción: de quién es,
 * cada cuánto se cobra, cuándo termina su periodo, cuánto paga y su estado.
 * Todavía no existe una pantalla de detalle, así que las filas no se abren.
 */
import { Head } from '@inertiajs/vue3';
import { Repeat } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import SelectField from '@/components/panel/SelectField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminLabel, adminPillTone } from '@/lib/adminLabels';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import subscriptionsRoutes from '@/routes/admin/subscriptions';
import { type BreadcrumbItem } from '@/types';

type SubscriptionStatus =
    | 'trialing'
    | 'active'
    | 'past_due'
    | 'cancelled'
    | 'expired';
type Cycle = 'monthly' | 'yearly';
type StatusFilter = 'all' | SubscriptionStatus;
type CycleFilter = 'all' | Cycle;

type SubscriberLite = {
    id: number;
    name: string;
    slug?: string | null;
    active: boolean;
    company_name?: string | null;
};

type SubscriptionRow = {
    id: number;
    subscriber: SubscriberLite;
    status: SubscriptionStatus;
    billing_cycle: Cycle;
    currency: string;
    subtotal_amount: number;
    discount_amount: number;
    tax_amount: number;
    total_amount: number;
    trial_ends_at: string | null;
    current_period_start: string | null;
    current_period_end: string | null;
    provider: string | null;
    provider_subscription_id: string | null;
    created_at?: string | null;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page?: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    subscriptions: Paginator<SubscriptionRow>;
    filters: {
        search?: string;
        status?: StatusFilter;
        cycle?: CycleFilter;
        page?: number;
    };
    counts: {
        all: number;
        trialing: number;
        active: number;
        past_due: number;
        cancelled: number;
        expired: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Suscripciones', href: subscriptionsRoutes.index().url },
];

const { filters, isLoading, hasFilters, clear } = useServerFilters(
    '/admin/subscriptions',
    {
        search: props.filters.search ?? '',
        status: (props.filters.status ?? 'all') as StatusFilter,
        cycle: (props.filters.cycle ?? 'all') as CycleFilter,
    },
    () => props.subscriptions.current_page,
);

const statusOptions = computed(() => [
    { value: 'all' as const, label: 'Todas', count: props.counts.all },
    {
        value: 'active' as const,
        label: 'Activas',
        count: props.counts.active,
    },
    {
        value: 'trialing' as const,
        label: 'En prueba',
        count: props.counts.trialing,
    },
    {
        value: 'past_due' as const,
        label: 'Pago atrasado',
        count: props.counts.past_due,
    },
    {
        value: 'cancelled' as const,
        label: 'Canceladas',
        count: props.counts.cancelled,
    },
    {
        value: 'expired' as const,
        label: 'Vencidas',
        count: props.counts.expired,
    },
]);

const cycleOptions = [
    { value: 'all' as const, label: 'Cualquiera' },
    { value: 'monthly' as const, label: 'Cada mes' },
    { value: 'yearly' as const, label: 'Cada año' },
];

const isPast = (value: string) => {
    const date = new Date(value.includes('T') ? value : `${value}T23:59:59`);

    return !Number.isNaN(date.getTime()) && date.getTime() < Date.now();
};

/** Empresa (si se llama distinto), ciclo de cobro y la fecha que importa ahora. */
function detail(s: SubscriptionRow): string {
    const company =
        s.subscriber?.company_name &&
        s.subscriber.company_name !== s.subscriber.name
            ? s.subscriber.company_name
            : null;

    let period: string | null = null;
    if (s.status === 'trialing' && s.trial_ends_at) {
        period = `La prueba ${isPast(s.trial_ends_at) ? 'terminó' : 'termina'} el ${formatDay(s.trial_ends_at)}`;
    } else if (s.current_period_end) {
        period = `El periodo ${isPast(s.current_period_end) ? 'terminó' : 'termina'} el ${formatDay(s.current_period_end)}`;
    }

    return [company, period].filter(Boolean).join(' · ');
}

function price(s: SubscriptionRow): string {
    const every =
        s.billing_cycle === 'yearly'
            ? ' al año'
            : s.billing_cycle === 'monthly'
              ? ' al mes'
              : '';

    return `${formatMoney(s.total_amount ?? 0, s.currency)}${every}`;
}
</script>

<template>
    <Head title="Suscripciones" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Suscripciones"
            description="Lo que cada cliente tiene contratado: cuánto paga, cada cuánto y en qué estado está."
        >
            <div class="space-y-4">
                <div
                    class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between"
                >
                    <FilterPills
                        v-model="filters.status"
                        label="Filtrar por estado"
                        :options="statusOptions"
                    />

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <SelectField
                            v-model="filters.cycle"
                            label="Se cobra"
                            :options="cycleOptions"
                        />
                        <SearchField
                            v-model="filters.search"
                            placeholder="Nombre del cliente"
                        />
                    </div>
                </div>

                <ListCount
                    :total="props.subscriptions.total"
                    one="suscripción"
                    many="suscripciones"
                    :loading="isLoading"
                />

                <EmptyState
                    v-if="props.subscriptions.data.length === 0"
                    :icon="Repeat"
                    :title="
                        hasFilters
                            ? 'No hay suscripciones con ese filtro'
                            : 'Todavía no hay suscripciones'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando un cliente contrate un plan, su suscripción aparecerá aquí.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        :class="panelButton.secondary"
                        @click="clear"
                    >
                        Quitar filtros
                    </button>
                </EmptyState>

                <DataList v-else>
                    <DataRow v-for="s in props.subscriptions.data" :key="s.id">
                        <template #title>
                            {{ s.subscriber?.name ?? 'Cliente sin nombre' }}
                        </template>
                        <template v-if="detail(s)" #meta>
                            {{ detail(s) }}
                        </template>
                        <template #aside>
                            <strong
                                class="text-base font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ price(s) }}
                            </strong>
                            <StatusPill
                                v-if="s.subscriber && !s.subscriber.active"
                                tone="neutral"
                            >
                                Cliente inactivo
                            </StatusPill>
                            <StatusPill :tone="adminPillTone(s.status)">
                                {{ adminLabel(s.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.subscriptions.current_page"
                    :last="props.subscriptions.last_page"
                    :prev-url="props.subscriptions.prev_page_url"
                    :next-url="props.subscriptions.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
