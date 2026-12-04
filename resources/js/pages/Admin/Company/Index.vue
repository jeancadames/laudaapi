<script setup lang="ts">
/**
 * Empresas (administración). Una fila por empresa cliente: nombre, su RNC y
 * si está activa. Toda la fila abre sus facturas y pagos; desde ahí se llega
 * a sus datos fiscales.
 */
import { Head } from '@inertiajs/vue3';
import { Building2 } from 'lucide-vue-next';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import adminCompany from '@/routes/admin/company';
import type { BreadcrumbItem } from '@/types';

type CompanyRow = {
    id: number;
    name: string;
    active: boolean;
    updated_at: string | null;
    tax_profile: {
        exists: boolean;
        legal_name: string | null;
        trade_name: string | null;
        country_code: string;
        tax_id: string | null;
        tax_id_type: string;
        updated_at: string | null;
    };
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
    companies: Paginator<CompanyRow>;
    filters?: { search?: string | null };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Empresas', href: adminCompany.index().url },
];

const { filters, isLoading, hasFilters, clear } = useServerFilters(
    '/admin/company',
    { search: props.filters?.search ?? '' },
    () => props.companies.current_page,
);

/** Razón social (si difiere del nombre) y RNC; o que aún no los ha dado. */
function detail(c: CompanyRow): string {
    const tax = c.tax_profile;
    if (!tax?.exists) return 'Aún no ha registrado sus datos fiscales';

    const legal =
        tax.legal_name && tax.legal_name !== c.name ? tax.legal_name : null;

    return (
        [legal, tax.tax_id ? `${tax.tax_id_type} ${tax.tax_id}` : null]
            .filter(Boolean)
            .join(' · ') || 'Datos fiscales registrados, sin RNC'
    );
}
</script>

<template>
    <Head title="Empresas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Empresas"
            description="Las empresas que son clientes de LAUDA. Toca una para ver sus facturas, sus pagos y sus datos fiscales."
        >
            <div class="space-y-4">
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
                >
                    <ListCount
                        :total="props.companies.total"
                        one="empresa"
                        many="empresas"
                        :loading="isLoading"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Nombre de la empresa"
                    />
                </div>

                <EmptyState
                    v-if="props.companies.data.length === 0"
                    :icon="Building2"
                    :title="
                        hasFilters
                            ? 'No hay empresas con ese nombre'
                            : 'Todavía no hay empresas'
                    "
                    :text="
                        hasFilters
                            ? 'Revisa cómo está escrito o quita la búsqueda.'
                            : 'Cuando un cliente active su cuenta, su empresa aparecerá aquí.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        :class="panelButton.secondary"
                        @click="clear"
                    >
                        Quitar búsqueda
                    </button>
                </EmptyState>

                <DataList v-else>
                    <DataRow
                        v-for="c in props.companies.data"
                        :key="c.id"
                        :href="`/admin/company/${c.id}/transactions`"
                    >
                        <template #title>{{ c.name }}</template>
                        <template #meta>{{ detail(c) }}</template>
                        <template #aside>
                            <StatusPill
                                v-if="!c.tax_profile?.exists"
                                tone="waiting"
                            >
                                Sin datos fiscales
                            </StatusPill>
                            <StatusPill :tone="c.active ? 'good' : 'neutral'">
                                {{ c.active ? 'Activa' : 'Inactiva' }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.companies.current_page"
                    :last="props.companies.last_page"
                    :prev-url="props.companies.prev_page_url"
                    :next-url="props.companies.next_page_url"
                />
            </div>
        </PortalPage>
    </AppLayout>
</template>
