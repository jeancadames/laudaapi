<script setup lang="ts">
/**
 * Solicitudes de contacto (administración). Lo que la gente escribe desde el
 * formulario de la página: una fila por mensaje, con quién escribe, sobre
 * qué, cuándo y si ya se leyó. Toda la fila abre el mensaje completo.
 */
import { Head, router } from '@inertiajs/vue3';
import { CheckCheck, Mail } from 'lucide-vue-next';
import { computed, ref } from 'vue';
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
import { formatDay } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import { index as adminContactsIndex } from '@/routes/admin/contacts';
import type { BreadcrumbItem } from '@/types';

type ContactRequest = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    company: string | null;
    topic: string | null;
    message: string | null;
    terms: boolean;
    metadata: Record<string, unknown> | null;
    read_at: string | null;
    created_at?: string;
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

type StatusFilter = 'all' | 'unread' | 'read';

const props = defineProps<{
    contacts: Paginator<ContactRequest>;
    filters: { search: string; status: StatusFilter };
    counts: { all: number; unread: number; read: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Solicitudes de contacto', href: adminContactsIndex().url },
];

const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/contacts',
    {
        search: props.filters.search ?? '',
        status: (props.filters.status ?? 'all') as StatusFilter,
    },
    () => props.contacts.current_page,
);

const statusOptions = computed(() => [
    { value: 'all' as const, label: 'Todas', count: props.counts.all },
    {
        value: 'unread' as const,
        label: 'Sin leer',
        count: props.counts.unread,
    },
    { value: 'read' as const, label: 'Leídas', count: props.counts.read },
]);

/** Empresa y asunto. */
const detail = (c: ContactRequest) =>
    [c.company, c.topic].filter(Boolean).join(' · ');

// El servidor solo marca todas desde el filtro «Sin leer».
const canMarkAll = computed(
    () => filters.status === 'unread' && props.counts.unread > 0,
);
const isMarkingAll = ref(false);

function markAllAsRead() {
    if (isMarkingAll.value) return;
    isMarkingAll.value = true;

    router.post(
        '/admin/contacts/read-all',
        { search: filters.search, status: filters.status },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (isMarkingAll.value = false),
            onSuccess: () =>
                router.reload({ only: ['contacts', 'counts', 'filters'] }),
        },
    );
}
</script>

<template>
    <Head title="Solicitudes de contacto" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Solicitudes de contacto"
            description="Lo que escriben desde el formulario de contacto de la página. Toca una para leerla completa."
        >
            <div class="space-y-4">
                <div
                    class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
                >
                    <FilterPills
                        v-model="filters.status"
                        label="Filtrar por leídas o sin leer"
                        :options="statusOptions"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Nombre o correo"
                    />
                </div>

                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <ListCount
                        :total="props.contacts.total"
                        one="solicitud"
                        many="solicitudes"
                        :loading="isLoading"
                    />
                    <button
                        v-if="canMarkAll"
                        type="button"
                        :class="panelButton.secondary"
                        :disabled="isMarkingAll"
                        @click="markAllAsRead"
                    >
                        <CheckCheck class="size-4" aria-hidden="true" />
                        {{
                            isMarkingAll
                                ? 'Marcando…'
                                : 'Marcar todas como leídas'
                        }}
                    </button>
                </div>

                <EmptyState
                    v-if="props.contacts.data.length === 0"
                    :icon="Mail"
                    :title="
                        filters.status === 'unread' && !filters.search
                            ? 'No hay solicitudes sin leer'
                            : hasFilters
                              ? 'No hay solicitudes con ese filtro'
                              : 'Todavía no hay solicitudes'
                    "
                    :text="
                        filters.status === 'unread' && !filters.search
                            ? 'Ya leíste todo lo que ha llegado.'
                            : hasFilters
                              ? 'Prueba con otra búsqueda o quita los filtros.'
                              : 'Cuando alguien escriba desde la página de LAUDA, lo verás aquí.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        :class="panelButton.secondary"
                        @click="clear"
                    >
                        Ver todas
                    </button>
                </EmptyState>

                <DataList v-else>
                    <DataRow
                        v-for="c in props.contacts.data"
                        :key="c.id"
                        :href="`/admin/contacts/${c.id}${query()}`"
                    >
                        <template #title>{{ c.name }}</template>
                        <template v-if="detail(c)" #meta>
                            {{ detail(c) }}
                        </template>
                        <template #aside>
                            <span
                                v-if="c.created_at"
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ formatDay(c.created_at) }}
                            </span>
                            <StatusPill
                                :tone="c.read_at ? 'neutral' : 'waiting'"
                            >
                                {{ c.read_at ? 'Leída' : 'Sin leer' }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.contacts.current_page"
                    :last="props.contacts.last_page"
                    :prev-url="props.contacts.prev_page_url"
                    :next-url="props.contacts.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
