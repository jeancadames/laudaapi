<script setup lang="ts">
/**
 * Diagnósticos (administración). Las empresas que pidieron el diagnóstico
 * inicial de LAUDA 360: una fila por solicitud, con quién la pidió, el
 * tamaño de la empresa, la fecha y en qué va. Toda la fila abre el detalle.
 */
import { Head } from '@inertiajs/vue3';
import { ClipboardList } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types';

type Row = {
    id: number;
    name: string;
    company: string | null;
    email: string;
    phone: string | null;
    company_size: string | null;
    main_challenge: string | null;
    assistance_level: string | null;
    status: string;
    assessment_id: number | null;
    assessment_is_active: boolean | null;
    assessment_inactivated_at: string | null;
    assessment_superseded_by_assessment_id: number | null;
    created_at: string | null;
};

const props = defineProps<{
    requests: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { search: string; status: string };
    counts: Record<string, number>;
    statuses: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Diagnósticos', href: '/admin/diagnosis-requests' },
];

const statusLabels: Record<string, string> = {
    pending: 'Pendiente',
    under_review: 'En revisión',
    more_info_required: 'Requiere información',
    approved: 'Aprobado',
    invited: 'Invitado',
    active: 'Acceso activo',
    inactive: 'Solicitud inactiva',
    rejected: 'Rechazado',
};

/** Ámbar donde la empresa espera a LAUDA; lo demás, informativo o cerrado. */
const statusTones: Record<string, PanelTone> = {
    pending: 'waiting',
    under_review: 'info',
    more_info_required: 'info',
    approved: 'info',
    invited: 'info',
    active: 'good',
    inactive: 'neutral',
    rejected: 'neutral',
};

const tabs = [
    { value: 'all', label: 'Todos' },
    { value: 'pending', label: 'Pendientes' },
    { value: 'under_review', label: 'En revisión' },
    { value: 'invited', label: 'Invitados' },
    { value: 'active', label: 'Acceso activo' },
    { value: 'inactive', label: 'Inactivas' },
    { value: 'rejected', label: 'Rechazados' },
];

const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/diagnosis-requests',
    {
        search: props.filters.search ?? '',
        status: props.filters.status || 'all',
    },
    () => props.requests.current_page,
);

const statusOptions = computed(() =>
    tabs.map((tab) => ({ ...tab, count: props.counts[tab.value] ?? 0 })),
);

/** Quién la pidió, el tamaño de la empresa y la modalidad que eligió. */
const detail = (row: Row) =>
    [row.name, row.company_size, row.assistance_level]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <Head title="Diagnósticos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Solicitudes de diagnóstico"
            description="Las empresas que pidieron el diagnóstico inicial de LAUDA 360, que no tiene costo. Toca una para revisarla y darle acceso."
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
                        placeholder="Empresa, contacto o correo"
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
                    :icon="ClipboardList"
                    :title="
                        hasFilters
                            ? 'No hay solicitudes con ese filtro'
                            : 'Todavía no hay solicitudes de diagnóstico'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando una empresa pida su diagnóstico, la verás aquí.'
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
                        v-for="row in props.requests.data"
                        :key="row.id"
                        :href="`/admin/diagnosis-requests/${row.id}${query()}`"
                    >
                        <template #title>
                            {{ row.company || 'Empresa no indicada' }}
                        </template>
                        <template v-if="detail(row)" #meta>
                            {{ detail(row) }}
                        </template>
                        <template #aside>
                            <span
                                v-if="row.created_at"
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ formatDay(row.created_at) }}
                            </span>
                            <StatusPill
                                v-if="row.assessment_id !== null"
                                :tone="
                                    row.assessment_is_active
                                        ? 'good'
                                        : 'neutral'
                                "
                            >
                                {{
                                    row.assessment_is_active
                                        ? 'Diagnóstico vigente'
                                        : 'Diagnóstico inactivo'
                                }}
                            </StatusPill>
                            <StatusPill
                                :tone="statusTones[row.status] ?? 'neutral'"
                            >
                                {{ statusLabels[row.status] || row.status }}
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
