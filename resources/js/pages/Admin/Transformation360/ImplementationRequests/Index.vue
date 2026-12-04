<script setup lang="ts">
/**
 * Solicitudes de implementación (administración). Lo que las empresas
 * pidieron implementar después de su plan: una fila por solicitud, con la
 * empresa, lo que pidió, quién la lleva en LAUDA y en qué va. Toda la fila
 * abre el detalle; desde esta lista no se cambia nada.
 */
import { Head } from '@inertiajs/vue3';
import { BriefcaseBusiness } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import ListCount from '@/components/panel/ListCount.vue';
import SearchField from '@/components/panel/SearchField.vue';
import SelectField from '@/components/panel/SelectField.vue';
import StatTile from '@/components/panel/StatTile.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types';

type Person = {
    name: string | null;
    email: string | null;
};

type QueueRequest = {
    id: number;
    company: {
        id: number;
        name: string;
    };
    assessment_id: number;
    plan_id: number;
    phase_capability_id: number;
    capability_key: string;
    capability_label: string;
    attempt: number;
    status: string;
    status_label: string;
    tenant_note: string | null;
    requested_at: string | null;
    requested_by: Person | null;
    assigned_to: Person | null;
    detail_url: string;
};

type Option = {
    value?: string;
    key?: string;
    label: string;
};

const props = defineProps<{
    requests: QueueRequest[];
    filters: {
        status: string | null;
        capability: string | null;
        search: string | null;
    };
    status_options: Option[];
    capability_options: Option[];
    summary: {
        total: number;
        requested: number;
        under_review: number;
        definition: number;
        awaiting_tenant: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    {
        title: 'Implementación',
        href: '/admin/transformation-360/implementation-requests',
    },
];

const { filters, isLoading, hasFilters, clear } = useServerFilters(
    '/admin/transformation-360/implementation-requests',
    {
        search: props.filters.search ?? '',
        status: props.filters.status || 'all',
        capability: props.filters.capability || 'all',
    },
    () => 1,
);

const statusOptions = computed(() => [
    { value: 'all', label: 'Todos' },
    ...props.status_options.map((option) => ({
        value: option.value ?? '',
        label: option.label,
    })),
]);

const capabilityOptions = computed(() => [
    { value: 'all', label: 'Todas' },
    ...props.capability_options.map((option) => ({
        value: option.key ?? '',
        label: option.label,
    })),
]);

/** Ámbar donde le toca a LAUDA; verde cuando la definición quedó acordada. */
const statusTones: Record<string, PanelTone> = {
    requested: 'waiting',
    under_lauda_review: 'info',
    definition_preparation: 'info',
    awaiting_tenant_review: 'info',
    changes_requested: 'waiting',
    definition_agreed: 'good',
    ready_for_commercial: 'good',
    cancelled: 'neutral',
};

/** Las que ya no necesitan a nadie de LAUDA a cargo. */
const CLOSED = ['definition_agreed', 'ready_for_commercial', 'cancelled'];

const person = (value: Person | null) => value?.name || value?.email || '';

/** Lo que pidió, quién lo pidió y si es un nuevo intento. */
function detail(item: QueueRequest): string {
    const by = person(item.requested_by);

    return [
        item.capability_label,
        by ? `La pidió ${by}` : null,
        item.attempt > 1 ? `Intento ${item.attempt}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Solicitudes de implementación" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Solicitudes de implementación"
            description="Lo que las empresas pidieron implementar después de su plan. Toca una para revisarla; abrirla no activa servicios ni inicia trabajos."
        >
            <div class="space-y-6">
                <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <StatTile label="Recibidas">
                        {{ props.summary.requested }}
                    </StatTile>
                    <StatTile label="En revisión por LAUDA">
                        {{ props.summary.under_review }}
                    </StatTile>
                    <StatTile label="Definición en preparación">
                        {{ props.summary.definition }}
                    </StatTile>
                    <StatTile label="Esperando a la empresa">
                        {{ props.summary.awaiting_tenant }}
                    </StatTile>
                </div>

                <div class="space-y-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <SelectField
                            v-model="filters.status"
                            label="Estado"
                            :options="statusOptions"
                            class="sm:max-w-64"
                        />
                        <SelectField
                            v-model="filters.capability"
                            label="Qué pidió"
                            :options="capabilityOptions"
                            class="sm:max-w-64"
                        />
                        <SearchField
                            v-model="filters.search"
                            placeholder="Empresa, lo que pidió o quien la pidió"
                            class="sm:flex-1"
                        />
                        <button
                            v-if="hasFilters"
                            type="button"
                            :class="panelButton.secondary"
                            @click="clear"
                        >
                            Quitar filtros
                        </button>
                    </div>

                    <ListCount
                        :total="props.requests.length"
                        one="solicitud"
                        many="solicitudes"
                        :loading="isLoading"
                    />

                    <EmptyState
                        v-if="props.requests.length === 0"
                        :icon="BriefcaseBusiness"
                        :title="
                            hasFilters
                                ? 'No hay solicitudes con ese filtro'
                                : 'Todavía no hay solicitudes de implementación'
                        "
                        :text="
                            hasFilters
                                ? 'Prueba con otra búsqueda o quita los filtros.'
                                : 'Cuando una empresa pida avanzar con la implementación, la verás aquí.'
                        "
                    />

                    <DataList v-else>
                        <DataRow
                            v-for="item in props.requests"
                            :key="item.id"
                            :href="item.detail_url"
                        >
                            <template #title>
                                {{ item.company.name }}
                            </template>
                            <template v-if="detail(item)" #meta>
                                {{ detail(item) }}
                            </template>
                            <template #aside>
                                <span
                                    v-if="item.requested_at"
                                    class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                                >
                                    {{ formatDay(item.requested_at) }}
                                </span>
                                <span
                                    v-if="person(item.assigned_to)"
                                    class="text-sm text-slate-700 dark:text-slate-300"
                                >
                                    La lleva {{ person(item.assigned_to) }}
                                </span>
                                <StatusPill
                                    v-else-if="!CLOSED.includes(item.status)"
                                    tone="waiting"
                                >
                                    Sin responsable
                                </StatusPill>
                                <StatusPill
                                    :tone="
                                        statusTones[item.status] ?? 'neutral'
                                    "
                                >
                                    {{ item.status_label }}
                                </StatusPill>
                            </template>
                        </DataRow>
                    </DataList>
                </div>
            </div>
        </PortalPage>
    </AppLayout>
</template>
