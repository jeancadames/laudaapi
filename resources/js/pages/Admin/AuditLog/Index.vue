<script setup lang="ts">
/**
 * Auditoría (administración). El registro de lo que se hace en LAUDA: una
 * línea por hecho, dicho en palabras (qué pasó, quién y cuándo). Toda la
 * línea abre el detalle.
 */
import { Head } from '@inertiajs/vue3';
import { ScrollText } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import SelectField from '@/components/panel/SelectField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminDateTime } from '@/lib/adminLabels';
import {
    auditEventFailed,
    auditEventLabel,
    auditModelLabel,
} from '@/lib/auditEvents';
import { dashboard } from '@/routes';
import auditlog from '@/routes/admin/auditlog';
import { type BreadcrumbItem } from '@/types';

type UserLite = { id: number; name: string; email: string };

type AuditLog = {
    id: number;
    event: string;
    model_type: string | null;
    model_id: number | null;
    data: Record<string, unknown> | null;
    ip: string | null;
    user_agent: string | null;
    user_id: number | null;
    created_at: string;
    user?: UserLite | null;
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
    logs: Paginator<AuditLog>;
    filters: {
        search: string;
        event: string;
        model_type: string;
        user_id: number | null;
        ip: string;
    };
    events: string[];
    modelTypes: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Auditoría', href: auditlog.index().url },
];

// `user_id` e `ip` solo llegan por la dirección; se conservan al filtrar.
const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/auditlog',
    {
        search: props.filters.search ?? '',
        event: props.filters.event || 'all',
        model_type: props.filters.model_type || 'all',
        user_id: props.filters.user_id ? String(props.filters.user_id) : '',
        ip: props.filters.ip ?? '',
    },
    () => props.logs.current_page,
    ['search', 'user_id', 'ip'],
);

const byLabel = (a: { label: string }, b: { label: string }) =>
    a.label.localeCompare(b.label, 'es');

const eventOptions = computed(() => [
    { value: 'all', label: 'Todo' },
    ...props.events
        .map((value) => ({ value, label: auditEventLabel(value) }))
        .sort(byLabel),
]);

const modelOptions = computed(() => [
    { value: 'all', label: 'Todo' },
    ...props.modelTypes
        .map((value) => ({ value, label: auditModelLabel(value) }))
        .sort(byLabel),
]);

/** Quién lo hizo y sobre qué. */
function detail(log: AuditLog): string {
    const who =
        log.user?.name ??
        log.user?.email ??
        (log.user_id ? `Usuario ${log.user_id}` : 'Sin usuario identificado');
    const about = auditModelLabel(log.model_type);

    return [who, about].filter(Boolean).join(' · ');
}
</script>

<template>
    <Head title="Auditoría" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Auditoría"
            description="El registro de lo que se hace en LAUDA: qué pasó, quién lo hizo y cuándo. Toca una línea para ver el detalle."
        >
            <div class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <SelectField
                        v-model="filters.event"
                        label="Qué pasó"
                        :options="eventOptions"
                        class="sm:max-w-72"
                    />
                    <SelectField
                        v-model="filters.model_type"
                        label="Sobre qué"
                        :options="modelOptions"
                        class="sm:max-w-60"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Correo, dirección IP o texto"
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

                <p
                    v-if="filters.user_id || filters.ip"
                    class="text-sm text-slate-700 dark:text-slate-300"
                >
                    Viendo solo lo
                    <template v-if="filters.user_id">
                        del usuario {{ filters.user_id }}
                    </template>
                    <template v-if="filters.user_id && filters.ip">
                        y
                    </template>
                    <template v-if="filters.ip">
                        hecho desde la dirección {{ filters.ip }}
                    </template>
                    .
                </p>

                <ListCount
                    :total="props.logs.total"
                    one="registro"
                    many="registros"
                    :loading="isLoading"
                />

                <EmptyState
                    v-if="props.logs.data.length === 0"
                    :icon="ScrollText"
                    :title="
                        hasFilters
                            ? 'No hay registros con ese filtro'
                            : 'Todavía no hay registros'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Lo que se haga en LAUDA quedará anotado aquí.'
                    "
                />

                <DataList v-else>
                    <DataRow
                        v-for="log in props.logs.data"
                        :key="log.id"
                        :href="`/admin/auditlog/${log.id}${query()}`"
                    >
                        <template #title>
                            {{ auditEventLabel(log.event) }}
                        </template>
                        <template #meta>{{ detail(log) }}</template>
                        <template #aside>
                            <span
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ adminDateTime(log.created_at) }}
                            </span>
                            <StatusPill
                                v-if="auditEventFailed(log.event)"
                                tone="bad"
                            >
                                Falló
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.logs.current_page"
                    :last="props.logs.last_page"
                    :prev-url="props.logs.prev_page_url"
                    :next-url="props.logs.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
