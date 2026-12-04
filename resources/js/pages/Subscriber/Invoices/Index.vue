<script setup lang="ts">
import { Head, router, Link } from '@inertiajs/vue3';
import { ReceiptText } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import Pager from '@/components/panel/Pager.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard, type PanelTone } from '@/components/panel/ui';
import { portalButton } from '@/components/portal/buttons';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

type InvoiceRow = {
    id: number;
    number: string;
    status: string;
    issued_on?: string | null;
    due_on?: string | null;
    currency: string;
    total: string;
    amount_paid: string;
    balance: string;
    document_class?: string | null;
    document_type?: string | null;
    fiscal_number?: string | null;
    hosted_invoice_url?: string | null;
    payment_url?: string | null;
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
        status: string;
        q: string;
        from?: string | null;
        to?: string | null;
    };
    invoices: Paginator<InvoiceRow>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Facturas', href: '/subscriber/invoices' },
];

// -------------------------
// local state (synced with server filters)
// -------------------------
const status = ref(props.filters.status ?? 'all');
const q = ref(props.filters.q ?? '');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const showAdvanced = ref(false);

// -------------------------
// helpers
// -------------------------
function normStatus(s: any) {
    return String(s ?? '')
        .toLowerCase()
        .trim();
}

function statusLabel(st: string) {
    const s = normStatus(st);
    if (s === 'draft') return 'Borrador';
    if (s === 'issued') return 'Por pagar';
    if (s === 'paid') return 'Pagada';
    if (s === 'void') return 'Anulada';
    if (s === 'overdue') return 'Vencida';
    return st || '—';
}

/** Verde = pagada · ámbar = por pagar · rojo = vencida · gris = borrador o anulada. */
function statusTone(st: string): PanelTone {
    const s = normStatus(st);
    if (s === 'paid') return 'good';
    if (s === 'overdue') return 'bad';
    if (s === 'issued') return 'waiting';
    return 'neutral';
}

const statusTabs = [
    ['all', 'Todas'],
    ['issued', 'Por pagar'],
    ['overdue', 'Vencidas'],
    ['paid', 'Pagadas'],
    ['void', 'Anuladas'],
] as const;

const rows = computed(() => props.invoices?.data ?? []);

const hasActiveFilters = computed(() => {
    return (
        (status.value && status.value !== 'all') ||
        !!q.value.trim() ||
        !!from.value ||
        !!to.value
    );
});

// Laravel envía «Anterior», los números de página y «Siguiente».
const pageLinks = computed(() => props.invoices?.links ?? []);
const currentPage = computed(
    () => Number(pageLinks.value.find((l) => l.active)?.label) || 1,
);
const lastPage = computed(
    () => Number(pageLinks.value[pageLinks.value.length - 2]?.label) || 1,
);

/**
 * «Lo que debes»: solo se afirma cuando la lista está completa a la vista
 * (una sola página y sin filtros); si no, el total podría quedarse corto.
 */
const owed = computed(() => {
    if (hasActiveFilters.value || lastPage.value > 1) return null;

    const unpaid = rows.value.filter(
        (inv) =>
            ['issued', 'overdue'].includes(normStatus(inv.status)) &&
            Number(inv.balance) > 0,
    );
    if (!unpaid.length) return null;

    const totals = new Map<string, number>();
    for (const inv of unpaid) {
        totals.set(
            inv.currency,
            (totals.get(inv.currency) ?? 0) + Number(inv.balance),
        );
    }

    const nextDue = unpaid
        .map((inv) => inv.due_on)
        .filter((day): day is string => !!day)
        .sort()[0];

    return {
        count: unpaid.length,
        overdue: unpaid.some((inv) => normStatus(inv.status) === 'overdue'),
        totals: [...totals].map(([currency, amount]) =>
            formatMoney(amount, currency),
        ),
        nextDue: nextDue ? formatDay(nextDue) : null,
        payUrl: unpaid.length === 1 ? (unpaid[0].payment_url ?? null) : null,
    };
});

// -------------------------
// actions
// -------------------------
function applyFilters() {
    router.get(
        '/subscriber/invoices',
        {
            status: status.value,
            q: q.value.trim(),
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function clearFilters() {
    status.value = 'all';
    q.value = '';
    from.value = '';
    to.value = '';
    applyFilters();
}

function setStatus(s: string) {
    status.value = s;
    // aquí lo aplicamos de inmediato porque es un “tab”
    applyFilters();
}
</script>

<template>
    <Head title="Facturas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.company.name"
            title="Facturas"
            description="Tus facturas de LAUDA: lo que se cobró, lo que ya pagaste y lo que queda pendiente."
        >
            <section
                v-if="owed"
                aria-labelledby="owed-title"
                :class="[
                    panelCard,
                    'flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between',
                ]"
            >
                <div class="min-w-0">
                    <h2
                        id="owed-title"
                        class="text-base font-semibold text-slate-950 dark:text-white"
                    >
                        {{
                            owed.count === 1
                                ? 'Tienes 1 factura por pagar'
                                : `Tienes ${owed.count} facturas por pagar`
                        }}
                    </h2>
                    <p
                        class="mt-1 text-[26px] leading-8 font-bold tracking-tight text-slate-950 tabular-nums dark:text-white"
                    >
                        <span
                            v-for="total in owed.totals"
                            :key="total"
                            class="block"
                            >{{ total }}</span
                        >
                    </p>
                    <p
                        class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-400"
                    >
                        <template v-if="owed.overdue"
                            >Hay al menos una vencida.</template
                        >
                        <template v-else-if="owed.nextDue"
                            >La próxima vence el {{ owed.nextDue }}.</template
                        >
                    </p>
                </div>
                <a
                    v-if="owed.payUrl"
                    :href="owed.payUrl"
                    target="_blank"
                    rel="noopener"
                    class="w-full shrink-0 sm:w-auto"
                    :class="panelButton.primary"
                    >Pagar ahora</a
                >
            </section>

            <div class="space-y-3">
                <div
                    class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
                >
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Filtrar por estado"
                    >
                        <button
                            v-for="[value, label] in statusTabs"
                            :key="value"
                            type="button"
                            class="min-h-10 rounded-full border px-4 text-[15px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500"
                            :class="
                                status === value
                                    ? 'border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950'
                                    : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200'
                            "
                            :aria-pressed="status === value"
                            @click="setStatus(value)"
                        >
                            {{ label }}
                        </button>
                    </div>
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
                    class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[2fr_1fr_1fr_auto] md:items-end dark:border-slate-800 dark:bg-slate-950"
                    @submit.prevent="applyFilters"
                >
                    <label class="block text-sm">
                        <span
                            class="font-medium text-slate-700 dark:text-slate-300"
                            >Número de factura o comprobante</span
                        >
                        <input
                            v-model="q"
                            type="search"
                            class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-800 dark:bg-slate-950"
                            placeholder="Ej. LAUDA-0001 o E310000000001"
                        />
                    </label>
                    <label class="block text-sm">
                        <span
                            class="font-medium text-slate-700 dark:text-slate-300"
                            >Emitida desde</span
                        >
                        <input
                            v-model="from"
                            type="date"
                            class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-800 dark:bg-slate-950"
                        />
                    </label>
                    <label class="block text-sm">
                        <span
                            class="font-medium text-slate-700 dark:text-slate-300"
                            >Hasta</span
                        >
                        <input
                            v-model="to"
                            type="date"
                            class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-800 dark:bg-slate-950"
                        />
                    </label>
                    <button type="submit" :class="panelButton.dark">
                        Buscar
                    </button>
                </form>
            </div>

            <EmptyState
                v-if="rows.length === 0"
                :icon="ReceiptText"
                :title="
                    hasActiveFilters
                        ? 'No hay facturas con estos filtros'
                        : 'Todavía no tienes facturas'
                "
                :text="
                    hasActiveFilters
                        ? 'Prueba con otro estado o quita los filtros.'
                        : 'Aquí aparecerán cuando contrates una aplicación.'
                "
            />

            <ul
                v-else
                :class="[
                    panelCard,
                    'divide-y divide-slate-200/80 dark:divide-slate-800',
                ]"
            >
                <li
                    v-for="inv in rows"
                    :key="inv.id"
                    class="flex flex-col gap-4 p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between"
                >
                    <div class="min-w-0 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2
                                class="text-base font-semibold break-all text-slate-950 dark:text-white"
                            >
                                Factura {{ inv.number }}
                            </h2>
                            <StatusPill :tone="statusTone(inv.status)">
                                {{ statusLabel(inv.status) }}
                            </StatusPill>
                        </div>
                        <p
                            class="text-sm leading-6 text-slate-600 dark:text-slate-400"
                        >
                            Emitida el {{ formatDay(inv.issued_on) }}
                            <template v-if="inv.due_on">
                                · Vence el {{ formatDay(inv.due_on) }}</template
                            >
                            <template v-if="inv.fiscal_number">
                                · Comprobante {{ inv.fiscal_number }}</template
                            >
                        </p>
                    </div>
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between lg:justify-end lg:gap-5"
                    >
                        <div class="lg:text-right">
                            <p
                                class="text-lg font-bold text-slate-950 tabular-nums dark:text-white"
                            >
                                {{ formatMoney(inv.total, inv.currency) }}
                            </p>
                            <p
                                v-if="
                                    Number(inv.balance) > 0 &&
                                    Number(inv.balance) !== Number(inv.total)
                                "
                                class="text-sm font-semibold"
                                :class="
                                    normStatus(inv.status) === 'overdue'
                                        ? 'text-red-700 dark:text-red-300'
                                        : 'text-slate-700 dark:text-slate-300'
                                "
                            >
                                Falta
                                {{ formatMoney(inv.balance, inv.currency) }}
                            </p>
                        </div>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <a
                                v-if="inv.payment_url"
                                :href="inv.payment_url"
                                target="_blank"
                                rel="noopener"
                                :class="panelButton.primary"
                                >Pagar</a
                            >
                            <Link
                                :href="`/subscriber/invoices/${inv.id}`"
                                :class="panelButton.secondary"
                                >Ver factura</Link
                            >
                        </div>
                    </div>
                </li>
            </ul>

            <Pager
                :current="currentPage"
                :last="lastPage"
                :prev-url="pageLinks[0]?.url ?? null"
                :next-url="pageLinks[pageLinks.length - 1]?.url ?? null"
            />
        </PortalPage>
    </AppLayout>
</template>
