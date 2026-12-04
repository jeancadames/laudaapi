<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Banknote } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FilterPills from '@/components/panel/FilterPills.vue';
import Pager from '@/components/panel/Pager.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import { portalButton } from '@/components/portal/buttons';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

type PaymentRow = {
    id: number;
    method: string;
    currency: string;
    amount: string;
    paid_at?: string | null;
    reference?: string | null;
    invoice?: {
        id: number;
        number: string;
        status: string;
        currency: string;
        total: string;
    } | null;
};

type LinkItem = { url: string | null; label: string; active: boolean };

type Paginator<T> = {
    data: T[];
    links: LinkItem[];
    meta?: any;
};

const props = defineProps<{
    company: { id: number; name: string; currency: string; timezone: string };
    filters: {
        method: string;
        status: string;
        q: string;
        from?: string | null;
        to?: string | null;
    };
    payments: Paginator<PaymentRow>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Pagos', href: '/subscriber/payments' },
];

// -------------------------
// local state (synced with server filters)
// -------------------------
const method = ref(props.filters.method ?? 'all');
const status = ref<PaidFilter>((props.filters.status as PaidFilter) ?? 'all');
const q = ref(props.filters.q ?? '');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const showAdvanced = ref(false);

// -------------------------
// helpers
// -------------------------
function norm(s: any) {
    return String(s ?? '')
        .toLowerCase()
        .trim();
}

/** Qué es la fila, en palabras: «Pago con tarjeta», «Pago por transferencia»… */
function paymentTitle(m: string) {
    const x = norm(m);
    if (x === 'card') return 'Pago con tarjeta';
    if (x === 'bank_transfer') return 'Pago por transferencia';
    if (x === 'cash') return 'Pago en efectivo';
    if (x === 'check') return 'Pago con cheque';
    return 'Pago';
}

type PaidFilter = 'all' | 'paid' | 'unpaid';

const statusOptions: { value: PaidFilter; label: string }[] = [
    { value: 'all', label: 'Todos' },
    { value: 'paid', label: 'Recibidos' },
    { value: 'unpaid', label: 'En revisión' },
];

const rows = computed(() => props.payments?.data ?? []);

const hasActiveFilters = computed(() => {
    return (
        (method.value && method.value !== 'all') ||
        (status.value && status.value !== 'all') ||
        !!q.value.trim() ||
        !!from.value ||
        !!to.value
    );
});

// -------------------------
// actions
// -------------------------
function applyFilters() {
    router.get(
        '/subscriber/payments',
        {
            method: method.value,
            status: status.value,
            q: q.value.trim(),
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function clearFilters() {
    method.value = 'all';
    status.value = 'all';
    q.value = '';
    from.value = '';
    to.value = '';
    applyFilters();
}

function setPaidStatus(s: PaidFilter) {
    status.value = s;
    applyFilters(); // tab = aplica inmediato
}

// Laravel envía «Anterior», los números de página y «Siguiente».
const pageLinks = computed(() => props.payments?.links ?? []);
const currentPage = computed(
    () => Number(pageLinks.value.find((l) => l.active)?.label) || 1,
);
const lastPage = computed(
    () => Number(pageLinks.value[pageLinks.value.length - 2]?.label) || 1,
);
</script>

<template>
    <Head title="Pagos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Pagos"
            description="Los pagos que hiciste a LAUDA y la factura que cubre cada uno."
        >
            <div class="space-y-3">
                <div
                    class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
                >
                    <FilterPills
                        label="Filtrar por estado"
                        :options="statusOptions"
                        :model-value="status"
                        @update:model-value="setPaidStatus"
                    />
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :class="panelButton.secondary"
                            :aria-expanded="showAdvanced"
                            @click="showAdvanced = !showAdvanced"
                        >
                            {{ showAdvanced ? 'Ocultar búsqueda' : 'Buscar' }}
                        </button>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            :class="portalButton.link"
                            @click="clearFilters"
                        >
                            Quitar filtros
                        </button>
                    </div>
                </div>

                <form
                    v-if="showAdvanced"
                    :class="[
                        panelCard,
                        'panel-form grid gap-4 p-5 md:grid-cols-[1fr_2fr_1fr_1fr_auto] md:items-end',
                    ]"
                    @submit.prevent="applyFilters"
                >
                    <label>
                        Forma de pago
                        <select v-model="method">
                            <option value="all">Todas</option>
                            <option value="card">Tarjeta</option>
                            <option value="bank_transfer">Transferencia</option>
                            <option value="cash">Efectivo</option>
                            <option value="check">Cheque</option>
                            <option value="other">Otra</option>
                        </select>
                    </label>
                    <label>
                        Referencia o número de factura
                        <input v-model="q" type="search" />
                    </label>
                    <label>
                        Pagado desde
                        <input v-model="from" type="date" />
                    </label>
                    <label>
                        Hasta
                        <input v-model="to" type="date" />
                    </label>
                    <button type="submit" :class="panelButton.dark">
                        Buscar
                    </button>
                </form>
            </div>

            <EmptyState
                v-if="rows.length === 0"
                :icon="Banknote"
                :title="
                    hasActiveFilters
                        ? 'No hay pagos con estos filtros'
                        : 'Todavía no hay pagos registrados'
                "
                :text="
                    hasActiveFilters
                        ? 'Prueba con otro estado o quita los filtros.'
                        : 'Cuando pagues una factura, el pago aparecerá aquí.'
                "
            />

            <DataList v-else>
                <DataRow
                    v-for="p in rows"
                    :key="p.id"
                    :href="`/subscriber/payments/${p.id}`"
                >
                    <template #title>{{ paymentTitle(p.method) }}</template>
                    <template #meta>
                        <template v-if="p.paid_at">{{
                            formatDay(p.paid_at)
                        }}</template>
                        <template v-else>Lo estamos revisando</template>
                        <template v-if="p.invoice">
                            · Factura {{ p.invoice.number }}</template
                        >
                        <template v-if="p.reference">
                            · Referencia {{ p.reference }}</template
                        >
                    </template>
                    <template #aside>
                        <span
                            class="text-lg font-bold text-slate-950 tabular-nums dark:text-white"
                            >{{ formatMoney(p.amount, p.currency) }}</span
                        >
                        <StatusPill :tone="p.paid_at ? 'good' : 'waiting'">
                            {{ p.paid_at ? 'Recibido' : 'En revisión' }}
                        </StatusPill>
                    </template>
                </DataRow>
            </DataList>

            <Pager
                :current="currentPage"
                :last="lastPage"
                :prev-url="pageLinks[0]?.url ?? null"
                :next-url="pageLinks[pageLinks.length - 1]?.url ?? null"
            />
        </PortalPage>
    </AppLayout>
</template>
