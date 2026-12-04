<script setup lang="ts">
/**
 * Pagos (administración). Primero lo que espera una decisión —los
 * comprobantes de transferencia— y después la lista: una fila por pago con
 * cliente, monto, fecha y estado. Toda la fila abre el detalle.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { Banknote, Search } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import BusinessTransferReview from '@/components/BusinessTransferReview.vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import Pager from '@/components/panel/Pager.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminLabel } from '@/lib/adminLabels';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import paymentsRoutes from '@/routes/admin/payments';
import type { BreadcrumbItem } from '@/types';

type MethodFilter =
    | 'all'
    | 'card'
    | 'bank_transfer'
    | 'cash'
    | 'check'
    | 'other';
type StatusFilter = 'all' | 'paid' | 'unpaid';

type PaymentRow = {
    id: number;
    method: string;
    currency: string;
    amount: string | number;
    paid_at: string | null;
    reference: string | null;
    invoice: {
        id: number;
        number: string;
        status: string;
        total: unknown;
        currency: string;
    } | null;
    company: { id: number; name: string } | null;
    created_at: string | null;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Counts = Record<string, number>;

const props = defineProps<{
    transferProofs?: {
        data: {
            id: number;
            company: string;
            invoice: string;
            currency: string;
            reference: string;
            file_url: string;
            review_url: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
    payments: Paginator<PaymentRow>;
    filters: { search: string; method: MethodFilter; status: StatusFilter };
    counts: Counts;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Pagos', href: paymentsRoutes.index().url },
];

const isLoading = ref(false);
let unsubs: Array<() => void> = [];
onMounted(() => {
    unsubs = [
        router.on('start', () => (isLoading.value = true)),
        router.on('finish', () => (isLoading.value = false)),
    ];
});
onBeforeUnmount(() => unsubs.forEach((off) => off()));

const search = ref(props.filters?.search ?? '');
const method = ref<MethodFilter>(props.filters?.method ?? 'all');
const status = ref<StatusFilter>(props.filters?.status ?? 'all');

// El servidor entrega los conteos por método como `method_xxx` o `method:xxx`.
function getCount(key: string, fallback = 0) {
    return (props.counts ?? {})[key] ?? fallback;
}
function methodCount(key: string) {
    return getCount(`method_${key}`, getCount(`method:${key}`, 0));
}

function buildQS(
    override?: Partial<{
        search: string;
        method: MethodFilter;
        status: StatusFilter;
        page: number;
    }>,
) {
    const params = new URLSearchParams();
    const s = override?.search ?? search.value;
    const m = override?.method ?? method.value;
    const st = override?.status ?? status.value;
    const p = override?.page ?? props.payments.current_page;

    if (s) params.set('search', s);
    if (m && m !== 'all') params.set('method', m);
    if (st && st !== 'all') params.set('status', st);
    if (p && p > 1) params.set('page', String(p));

    const qs = params.toString();

    return qs ? `?${qs}` : '';
}

function applyFilters(
    next?: Partial<{
        search: string;
        method: MethodFilter;
        status: StatusFilter;
    }>,
) {
    const qs = buildQS({
        search: next?.search ?? search.value,
        method: next?.method ?? method.value,
        status: next?.status ?? status.value,
        page: 1,
    });

    router.get(
        `/admin/payments${qs}`,
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

let timer: number | null = null;
watch(search, (value) => {
    if (timer) window.clearTimeout(timer);
    timer = window.setTimeout(() => applyFilters({ search: value }), 350);
});
watch(method, (value) => applyFilters({ method: value }));
watch(status, (value) => applyFilters({ status: value }));

const statusOptions = computed(() => [
    {
        value: 'all' as const,
        label: 'Todos',
        count: getCount('all', props.payments.total),
    },
    {
        value: 'unpaid' as const,
        label: 'Sin confirmar',
        count: getCount('unpaid', 0),
    },
    {
        value: 'paid' as const,
        label: 'Recibidos',
        count: getCount('paid', 0),
    },
]);

const methodOptions = computed(() =>
    (['card', 'bank_transfer', 'cash', 'check', 'other'] as const).map(
        (value) => ({
            value,
            label: `${adminLabel(value)} (${methodCount(value)})`,
        }),
    ),
);

const hasFilters = computed(
    () => !!search.value || method.value !== 'all' || status.value !== 'all',
);

function clearFilters() {
    search.value = '';
    method.value = 'all';
    status.value = 'all';
}

const proofs = computed(() => props.transferProofs?.data ?? []);
const showProofs = computed(
    () => proofs.value.length > 0 || !!props.transferProofs?.prev_page_url,
);

function detail(row: PaymentRow): string {
    return [
        adminLabel(row.method),
        row.reference ? `Referencia ${row.reference}` : null,
        row.invoice?.number ? `Factura ${row.invoice.number}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Pagos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            title="Pagos"
            description="Los pagos que han hecho tus clientes. Toca uno para ver su detalle."
        >
            <PortalSection
                v-if="showProofs"
                heading-id="transfer-reviews"
                title="Comprobantes por revisar"
                :count="proofs.length || null"
                description="Compara cada comprobante con el banco y confirma o rechaza el pago."
            >
                <div :class="[panelCard, 'px-4 sm:px-5']">
                    <BusinessTransferReview
                        v-for="proof in proofs"
                        :key="proof.id"
                        :proof="proof"
                        class="first:border-t-0"
                    />
                </div>
                <nav
                    v-if="
                        props.transferProofs?.prev_page_url ||
                        props.transferProofs?.next_page_url
                    "
                    class="flex gap-5 text-sm font-semibold underline underline-offset-4"
                    aria-label="Páginas de comprobantes"
                >
                    <Link
                        v-if="props.transferProofs?.prev_page_url"
                        :href="props.transferProofs.prev_page_url"
                        >Anteriores</Link
                    >
                    <Link
                        v-if="props.transferProofs?.next_page_url"
                        :href="props.transferProofs.next_page_url"
                        >Siguientes</Link
                    >
                </nav>
            </PortalSection>

            <PortalSection heading-id="payments-list" title="Todos los pagos">
                <div
                    class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
                >
                    <FilterPills
                        v-model="status"
                        label="Filtrar por estado"
                        :options="statusOptions"
                    />

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <label
                            class="grid gap-1 text-sm font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Forma de pago
                            <select
                                v-model="method"
                                class="min-h-11 rounded-xl border border-slate-300 bg-white px-3 text-[15px] font-medium text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                            >
                                <option value="all">Todas</option>
                                <option
                                    v-for="option in methodOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                        </label>

                        <label
                            class="grid gap-1 text-sm font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Buscar
                            <span class="relative block">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-500"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="search"
                                    type="search"
                                    placeholder="Cliente, referencia o factura"
                                    class="min-h-11 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-9 text-[15px] font-medium text-slate-900 placeholder:font-normal placeholder:text-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 sm:w-72 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                />
                            </span>
                        </label>
                    </div>
                </div>

                <p
                    class="text-sm text-slate-600 dark:text-slate-400"
                    role="status"
                    aria-live="polite"
                >
                    <template v-if="isLoading">Buscando…</template>
                    <template v-else-if="props.payments.total === 1"
                        >1 pago</template
                    >
                    <template v-else>{{ props.payments.total }} pagos</template>
                </p>

                <EmptyState
                    v-if="props.payments.data.length === 0"
                    :icon="Banknote"
                    :title="
                        hasFilters
                            ? 'No hay pagos con ese filtro'
                            : 'Todavía no hay pagos'
                    "
                    :text="
                        hasFilters
                            ? 'Prueba con otra búsqueda o quita los filtros.'
                            : 'Cuando un cliente pague, lo verás aquí.'
                    "
                >
                    <button
                        v-if="hasFilters"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 text-[15px] font-semibold text-slate-900 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        @click="clearFilters"
                    >
                        Quitar filtros
                    </button>
                </EmptyState>

                <DataList v-else>
                    <DataRow
                        v-for="p in props.payments.data"
                        :key="p.id"
                        :href="`/admin/payments/${p.id}${buildQS()}`"
                    >
                        <template #title>
                            {{ p.company?.name ?? 'Cliente sin nombre' }}
                        </template>
                        <template #meta>{{ detail(p) }}</template>
                        <template #aside>
                            <span
                                class="text-sm text-slate-600 tabular-nums dark:text-slate-400"
                            >
                                {{
                                    p.paid_at
                                        ? formatDay(p.paid_at)
                                        : 'Sin fecha de pago'
                                }}
                            </span>
                            <strong
                                class="text-base font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ formatMoney(p.amount, p.currency) }}
                            </strong>
                            <StatusPill :tone="p.paid_at ? 'good' : 'waiting'">
                                {{ p.paid_at ? 'Recibido' : 'Sin confirmar' }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>

                <Pager
                    :current="props.payments.current_page"
                    :last="props.payments.last_page"
                    :prev-url="props.payments.prev_page_url"
                    :next-url="props.payments.next_page_url"
                />
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
