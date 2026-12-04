<script setup lang="ts">
/**
 * Registro de errores (administración). Los fallos que ocurrieron en LAUDA:
 * una línea por error, con el mensaje, en qué pantalla pasó, a quién, cuándo
 * fue la última vez y cuántas veces se repitió. Toda la línea abre el detalle.
 */
import { Head } from '@inertiajs/vue3';
import { Bug } from 'lucide-vue-next';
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
    errorLevelLabel,
    errorLevelTone,
    errorPath,
    errorTypeName,
} from '@/lib/errorLevels';
import { dashboard } from '@/routes';
import errorlog from '@/routes/admin/errorlog';
import { type BreadcrumbItem } from '@/types';

type UserLite = { id: number; name: string; email: string };

type ErrorLog = {
    id: number;
    level: string;
    message: string;
    type: string | null;
    fingerprint?: string | null;
    method: string | null;
    url: string | null;
    route?: string | null;
    request_id?: string | null;
    status_code?: number | null;
    ip: string | null;
    user_agent: string | null;
    user_id: number | null;
    user?: UserLite | null;
    occurrences?: number;
    first_seen_at?: string;
    last_seen_at?: string;
    created_at?: string;
};

type Paginator<T> = {
    data: Array<T | null | undefined>;
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    logs: Paginator<ErrorLog>;
    filters: {
        search: string;
        level: string;
        type: string;
        user_id: number | null;
        ip: string;
    };
    levels: string[];
    types: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Registro de errores', href: errorlog.index().url },
];

// `user_id` e `ip` solo llegan por la dirección; se conservan al filtrar.
const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/errorlog',
    {
        search: props.filters.search ?? '',
        level: props.filters.level || 'all',
        type: props.filters.type || 'all',
        user_id: props.filters.user_id ? String(props.filters.user_id) : '',
        ip: props.filters.ip ?? '',
    },
    () => props.logs.current_page,
    ['search', 'user_id', 'ip'],
);

/** El servidor puede enviar filas vacías: se descartan. */
const rows = computed(() =>
    (props.logs?.data ?? []).filter(
        (row): row is ErrorLog => !!row && typeof row.id === 'number',
    ),
);

const levelOptions = computed(() => [
    { value: 'all', label: 'Todas' },
    ...props.levels.map((value) => ({
        value,
        label: errorLevelLabel(value),
    })),
]);

const typeOptions = computed(() => [
    { value: 'all', label: 'Todos' },
    ...props.types.map((value) => ({ value, label: errorTypeName(value) })),
]);

/** En qué pantalla pasó y a quién. */
function detail(log: ErrorLog): string {
    const where = errorPath(log.url) || log.route || '';
    const who =
        log.user?.name ??
        log.user?.email ??
        (log.user_id ? `Usuario ${log.user_id}` : '');

    return [where ? `En ${where}` : null, who ? `A ${who}` : null]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Registro de errores" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Registro de errores"
            description="Los fallos que han ocurrido en LAUDA, para que soporte técnico encuentre la causa. Toca uno para ver el detalle."
        >
            <div class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <SelectField
                        v-model="filters.level"
                        label="Gravedad"
                        :options="levelOptions"
                    />
                    <SelectField
                        v-model="filters.type"
                        label="Tipo de error"
                        :options="typeOptions"
                        class="sm:max-w-64"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Mensaje, pantalla o correo"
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
                        ocurrido desde la dirección {{ filters.ip }}
                    </template>
                    .
                </p>

                <ListCount
                    :total="props.logs.total"
                    one="error"
                    many="errores"
                    :loading="isLoading"
                />

                <EmptyState
                    v-if="rows.length === 0"
                    :icon="Bug"
                    :title="
                        hasFilters
                            ? 'No hay errores con ese filtro'
                            : 'No hay errores registrados'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Si algo falla en LAUDA, quedará anotado aquí.'
                    "
                />

                <DataList v-else>
                    <DataRow
                        v-for="log in rows"
                        :key="log.id"
                        :href="`/admin/errorlog/${log.id}${query()}`"
                    >
                        <template #title>
                            <span class="line-clamp-2">{{ log.message }}</span>
                        </template>
                        <template v-if="detail(log)" #meta>
                            {{ detail(log) }}
                        </template>
                        <template #aside>
                            <span
                                v-if="log.last_seen_at || log.created_at"
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{
                                    adminDateTime(
                                        log.last_seen_at ?? log.created_at,
                                    )
                                }}
                            </span>
                            <span
                                v-if="(log.occurrences ?? 1) > 1"
                                class="text-sm font-semibold text-slate-800 tabular-nums dark:text-slate-200"
                            >
                                {{ log.occurrences }} veces
                            </span>
                            <StatusPill :tone="errorLevelTone(log.level)">
                                {{ errorLevelLabel(log.level) }}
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
