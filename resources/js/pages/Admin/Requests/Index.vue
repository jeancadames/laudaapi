<script setup lang="ts">
/**
 * Solicitudes de activación (administración). Una fila por persona que pidió
 * activar su cuenta: quién es, qué pidió, cuándo y en qué va. Toda la fila
 * abre el detalle.
 */
import { Head } from '@inertiajs/vue3';
import { Inbox } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    ACTIVATION_STATUSES,
    activationGroupLabel,
    activationLabel,
    activationLink,
    activationTone,
    type ActivationStatus,
} from '@/lib/activationRequests';
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import requestsRoutes from '@/routes/admin/requests';
import type { BreadcrumbItem } from '@/types';

type StatusFilter = 'all' | ActivationStatus;

type ActivationRequest = {
    id: number;
    contact_request_id: number | null;
    user_id: number | null;
    name: string;
    company: string;
    role: string | null;
    email: string;
    phone: string | null;
    topic: string;
    other_topic: string | null;
    system: string | null;
    volume: string | null;
    message: string | null;
    terms: boolean;
    status: ActivationStatus;
    trial_starts_at: string | null;
    trial_ends_at: string | null;
    trial_days: number;
    metadata: Record<string, unknown> | null;
    created_at?: string;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    requests: Paginator<ActivationRequest>;
    // El estado puede llegar con un valor antiguo: se valida abajo.
    filters: { search: string; status: unknown };
    counts: Partial<Record<StatusFilter, number>>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Solicitudes de activación', href: requestsRoutes.index().url },
];

const initialStatus: StatusFilter = ACTIVATION_STATUSES.includes(
    props.filters.status as ActivationStatus,
)
    ? (props.filters.status as ActivationStatus)
    : 'all';

const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/requests',
    { search: props.filters.search ?? '', status: initialStatus },
    () => props.requests.current_page,
);

const statusOptions = computed(() => [
    { value: 'all' as const, label: 'Todas', count: props.counts.all ?? 0 },
    ...ACTIVATION_STATUSES.map((value) => ({
        value,
        label: activationGroupLabel(value),
        count: props.counts[value] ?? 0,
    })),
]);

/** Empresa y lo que pidió. */
const detail = (r: ActivationRequest) =>
    [r.company, r.topic].filter(Boolean).join(' · ');

/** El enlace venció y la persona aún no lo había usado: no puede activar su cuenta. */
const linkExpired = (r: ActivationRequest) =>
    r.status === 'pending' && activationLink(r.metadata).expired;
</script>

<template>
    <Head title="Solicitudes de activación" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Solicitudes de activación"
            description="Las personas que pidieron activar su cuenta de LAUDA. Toca una para ver sus datos y lo que pidió."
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
                    <SearchField
                        v-model="filters.search"
                        placeholder="Nombre, correo o empresa"
                    />
                </div>

                <ListCount
                    :total="props.requests.total"
                    one="solicitud"
                    many="solicitudes"
                    :loading="isLoading"
                />

                <EmptyState
                    v-if="props.requests.data.length === 0"
                    :icon="Inbox"
                    :title="
                        hasFilters
                            ? 'No hay solicitudes con ese filtro'
                            : 'Todavía no hay solicitudes'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando alguien pida activar su cuenta desde la página de LAUDA, lo verás aquí.'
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
                    <DataRow
                        v-for="r in props.requests.data"
                        :key="r.id"
                        :href="`/admin/requests/${r.id}${query()}`"
                    >
                        <template #title>{{ r.name }}</template>
                        <template v-if="detail(r)" #meta>
                            {{ detail(r) }}
                        </template>
                        <template #aside>
                            <span
                                v-if="r.created_at"
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ formatDay(r.created_at) }}
                            </span>
                            <StatusPill v-if="linkExpired(r)" tone="bad">
                                Enlace vencido
                            </StatusPill>
                            <StatusPill :tone="activationTone(r.status)">
                                {{ activationLabel(r.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.requests.current_page"
                    :last="props.requests.last_page"
                    :prev-url="props.requests.prev_page_url"
                    :next-url="props.requests.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
