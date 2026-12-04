<script setup lang="ts">
/**
 * Facturas (administración). Arriba, cuánto falta por cobrar en cada moneda;
 * debajo, una fila por factura con cliente, fechas, monto y estado. Toda la
 * fila abre el detalle.
 */
import { Head } from '@inertiajs/vue3';
import { ReceiptText } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import ListCount from '@/components/panel/ListCount.vue';
import Pager from '@/components/panel/Pager.vue';
import SearchField from '@/components/panel/SearchField.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import { useServerFilters } from '@/composables/useServerFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminLabel, adminPillTone } from '@/lib/adminLabels';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import invoicesRoutes from '@/routes/admin/invoices';
import type { BreadcrumbItem } from '@/types';

type StatusFilter = 'all' | 'draft' | 'issued' | 'overdue' | 'paid' | 'void';

type InvoiceRow = {
    id: number;
    number: string;
    status: 'draft' | 'issued' | 'overdue' | 'paid' | 'void';
    currency: string;

    issued_on: string | null;
    due_on: string | null;

    total: string | number;
    amount_paid: string | number;
    balance: string | number;

    fiscal_number: string | null;
    document_class: string | null;
    document_type: string | null;

    items_count: number;

    company: { id: number; name: string } | null;
    created_at: string | null;
    updated_at: string | null;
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
    invoices: Paginator<InvoiceRow>;
    filters: { search: string; status: StatusFilter };
    counts: {
        all: number;
        by_status: Record<string, number>;
        totals: {
            total_invoiced: number;
            total_amount_paid_on_invoices: number;
            accounts_receivable: number;
            outstanding_issued_overdue: number;
        };
        totals_by_currency?: Array<{
            currency: string;
            total_invoiced: number;
            total_amount_paid_on_invoices: number;
            accounts_receivable: number;
        }>;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Facturas', href: invoicesRoutes.index().url },
];

const { filters, isLoading, query, hasFilters, clear } = useServerFilters(
    '/admin/invoices',
    {
        search: props.filters?.search ?? '',
        status: (props.filters?.status ?? 'all') as StatusFilter,
    },
    () => props.invoices.current_page,
);

const by = computed(() => props.counts?.by_status ?? {});

const statusOptions = computed(() => [
    {
        value: 'all' as const,
        label: 'Todas',
        count: props.counts?.all ?? props.invoices.total,
    },
    {
        value: 'issued' as const,
        label: 'Emitidas',
        count: by.value.issued ?? 0,
    },
    {
        value: 'overdue' as const,
        label: 'Vencidas',
        count: by.value.overdue ?? 0,
    },
    { value: 'paid' as const, label: 'Pagadas', count: by.value.paid ?? 0 },
    {
        value: 'draft' as const,
        label: 'Borradores',
        count: by.value.draft ?? 0,
    },
    { value: 'void' as const, label: 'Anuladas', count: by.value.void ?? 0 },
]);

/** Los totales se separan por moneda: nunca se suman pesos con dólares. */
const totalsByCurrency = computed(() => props.counts?.totals_by_currency ?? []);

const currencyName = (code: string) =>
    ({ DOP: 'Pesos', USD: 'Dólares', EUR: 'Euros' })[
        String(code).toUpperCase()
    ] ?? code;

/** Número, emisión y vencimiento: lo que identifica la factura en una línea. */
function detail(inv: InvoiceRow): string {
    const open = inv.status === 'issued' || inv.status === 'overdue';

    return [
        inv.number,
        inv.issued_on
            ? `${inv.status === 'draft' ? 'Con fecha del' : 'Emitida el'} ${formatDay(inv.issued_on)}`
            : null,
        open && inv.due_on
            ? `${inv.status === 'overdue' ? 'Venció' : 'Vence'} el ${formatDay(inv.due_on)}`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** Pago parcial: cuánto falta todavía. */
function remaining(inv: InvoiceRow): string | null {
    const open = inv.status === 'issued' || inv.status === 'overdue';
    const paid = Number(inv.amount_paid);
    const balance = Number(inv.balance);

    return open && paid > 0 && balance > 0
        ? `Falta ${formatMoney(inv.balance, inv.currency)}`
        : null;
}
</script>

<template>
    <Head title="Facturas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Facturas"
            description="Las facturas emitidas a tus clientes. Toca una para ver su detalle."
        >
            <PortalSection
                v-if="totalsByCurrency.length"
                heading-id="invoice-totals"
                title="Por cobrar"
                description="Lo emitido y lo vencido que aún no se ha pagado. Cada moneda por separado."
            >
                <div
                    :class="[
                        panelCard,
                        'divide-y divide-slate-200/80 dark:divide-slate-800',
                    ]"
                >
                    <div
                        v-for="t in totalsByCurrency"
                        :key="t.currency"
                        class="grid gap-x-8 gap-y-2 px-5 py-4 sm:grid-cols-[9rem_minmax(0,1fr)] sm:items-center"
                    >
                        <p
                            class="text-base font-semibold text-slate-950 dark:text-white"
                        >
                            {{ currencyName(t.currency) }}
                            <span
                                class="font-normal text-slate-600 dark:text-slate-400"
                                >({{ t.currency }})</span
                            >
                        </p>
                        <dl class="grid gap-x-8 gap-y-1.5 sm:grid-cols-3">
                            <div
                                class="flex items-baseline justify-between gap-3 sm:block"
                            >
                                <dt
                                    class="text-sm text-slate-600 dark:text-slate-400"
                                >
                                    Por cobrar
                                </dt>
                                <dd
                                    class="text-lg font-bold text-slate-950 tabular-nums dark:text-white"
                                >
                                    {{
                                        formatMoney(
                                            t.accounts_receivable,
                                            t.currency,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex items-baseline justify-between gap-3 sm:block"
                            >
                                <dt
                                    class="text-sm text-slate-600 dark:text-slate-400"
                                >
                                    Cobrado
                                </dt>
                                <dd
                                    class="text-base font-semibold text-slate-800 tabular-nums dark:text-slate-200"
                                >
                                    {{
                                        formatMoney(
                                            t.total_amount_paid_on_invoices,
                                            t.currency,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex items-baseline justify-between gap-3 sm:block"
                            >
                                <dt
                                    class="text-sm text-slate-600 dark:text-slate-400"
                                >
                                    Facturado
                                </dt>
                                <dd
                                    class="text-base font-semibold text-slate-800 tabular-nums dark:text-slate-200"
                                >
                                    {{
                                        formatMoney(
                                            t.total_invoiced,
                                            t.currency,
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </PortalSection>

            <PortalSection heading-id="invoice-list" title="Todas las facturas">
                <div
                    class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
                >
                    <FilterPills
                        v-model="filters.status"
                        label="Filtrar por estado"
                        :options="statusOptions"
                    />
                    <SearchField
                        v-model="filters.search"
                        placeholder="Cliente, número o comprobante"
                    />
                </div>

                <ListCount
                    :total="props.invoices.total"
                    one="factura"
                    many="facturas"
                    :loading="isLoading"
                />

                <EmptyState
                    v-if="props.invoices.data.length === 0"
                    :icon="ReceiptText"
                    :title="
                        hasFilters
                            ? 'No hay facturas con ese filtro'
                            : 'Todavía no hay facturas'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando se emita la primera factura, la verás aquí.'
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
                        v-for="inv in props.invoices.data"
                        :key="inv.id"
                        :href="`/admin/invoices/${inv.id}${query()}`"
                    >
                        <template #title>
                            {{ inv.company?.name ?? 'Cliente sin nombre' }}
                        </template>
                        <template #meta>{{ detail(inv) }}</template>
                        <template #aside>
                            <span
                                v-if="remaining(inv)"
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{ remaining(inv) }}
                            </span>
                            <strong
                                class="text-base font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ formatMoney(inv.total, inv.currency) }}
                            </strong>
                            <StatusPill :tone="adminPillTone(inv.status)">
                                {{ adminLabel(inv.status) }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.invoices.current_page"
                    :last="props.invoices.last_page"
                    :prev-url="props.invoices.prev_page_url"
                    :next-url="props.invoices.next_page_url"
                />
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
