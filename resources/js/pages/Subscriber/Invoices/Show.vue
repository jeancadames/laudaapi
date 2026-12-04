<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ExternalLink, Printer } from 'lucide-vue-next';
import { computed } from 'vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, type PanelTone } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { SUPPORT_PATH } from '@/lib/portalApps';
import { formatDay } from '@/lib/portalFormat';
import type { BreadcrumbItem } from '@/types';

type InvoiceItem = {
    id: number;
    description: string;
    quantity: number;
    unit_price: string;
    line_subtotal: string;
    discount_amount: string;
    tax_amount: string;
    line_total: string;
    service_name?: string | null;
    plan_name?: string | null;
    plan_code?: string | null;
    billing_cycle?: string | null;
};

type Company = {
    id: number;
    name: string;
    legal_name?: string | null;
    tax_id?: string | null;
    country?: string | null;
    currency: string;
    timezone: string;
};

type Invoice = {
    id: number;
    number: string;
    status: string;
    issued_on?: string | null;
    due_on?: string | null;
    period_start?: string | null;
    period_end?: string | null;
    currency: string;
    subtotal: string;
    discount_total: string;
    tax_total: string;
    total: string;
    amount_paid: string;
    balance: string;
    document_class?: string | null;
    document_type?: string | null;
    fiscal_number?: string | null;
    security_code?: string | null;
    hosted_invoice_url?: string | null;
    payment_url?: string | null;
    billing_cycle?: string | null;
    items: InvoiceItem[];
};

const props = defineProps<{
    company: Company;
    invoice: Invoice;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Facturas', href: '/subscriber/invoices' },
    {
        title: props.invoice.number,
        href: `/subscriber/invoices/${props.invoice.id}`,
    },
];

const balanceNumber = computed(() => Number(props.invoice.balance ?? 0));

const canPay = computed(
    () => balanceNumber.value > 0 && Boolean(props.invoice.payment_url),
);

const hasFiscalData = computed(
    () =>
        Boolean(props.invoice.document_class) ||
        Boolean(props.invoice.document_type) ||
        Boolean(props.invoice.fiscal_number) ||
        Boolean(props.invoice.security_code),
);

const customerName = computed(
    () => props.company.legal_name || props.company.name || 'Cliente',
);

function money(value: string | number | null | undefined): string {
    const amount = Number(value ?? 0);

    return new Intl.NumberFormat('es-DO', {
        style: 'currency',
        currency: props.invoice.currency || 'DOP',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number.isFinite(amount) ? amount : 0);
}

const dateLabel = (value?: string | null) => formatDay(value);

function cycleLabel(value?: string | null): string {
    const cycle = String(value ?? '').toLowerCase();

    if (cycle === 'monthly') return 'Mensual';
    if (cycle === 'yearly' || cycle === 'annual') return 'Anual';
    if (cycle === 'one_time' || cycle === 'once') return 'Pago único';

    // Un código desconocido no se muestra al cliente.
    return /^[a-z_]+$/.test(cycle) ? '' : value || '';
}

const status = computed(() => String(props.invoice.status ?? '').toLowerCase());

/** Las mismas palabras y colores que en el listado de facturas. */
const statusLabel = computed(
    () =>
        ({
            draft: 'Borrador',
            issued: 'Por pagar',
            paid: 'Pagada',
            overdue: 'Vencida',
            void: 'Anulada',
        })[status.value] ??
        (props.invoice.status || '—'),
);

const statusTone = computed<PanelTone>(() => {
    if (status.value === 'paid') return 'good';
    if (status.value === 'overdue') return 'bad';
    if (status.value === 'issued') return 'waiting';

    return 'neutral';
});

/** Lo primero que se lee: cuánto falta y para cuándo, en una frase. */
const summary = computed(() => {
    const due = props.invoice.due_on ? formatDay(props.invoice.due_on) : null;
    const owed = money(props.invoice.balance);

    if (status.value === 'void')
        return 'Esta factura fue anulada. No tienes que pagarla.';
    if (status.value === 'draft')
        return 'Esta factura todavía no se ha emitido.';
    if (status.value === 'paid' || balanceNumber.value <= 0)
        return 'Esta factura ya está pagada.';
    if (status.value === 'overdue')
        return due
            ? `Venció el ${due}. Te falta pagar ${owed}.`
            : `Está vencida. Te falta pagar ${owed}.`;

    return due
        ? `Vence el ${due}. Te falta pagar ${owed}.`
        : `Te falta pagar ${owed}.`;
});

/** Hay algo por pagar y la factura sigue vigente. */
const owes = computed(
    () =>
        balanceNumber.value > 0 &&
        status.value !== 'void' &&
        status.value !== 'draft',
);

/** «31» o «B01» no dicen nada: se muestra el nombre del comprobante. */
const documentTypes: Record<string, string> = {
    '31': 'Factura de crédito fiscal',
    '32': 'Factura de consumo',
    '33': 'Nota de débito',
    '34': 'Nota de crédito',
    '41': 'Comprobante de compras',
    '43': 'Gastos menores',
    '44': 'Régimen especial',
    '45': 'Comprobante gubernamental',
    '46': 'Comprobante de exportación',
    '47': 'Pago al exterior',
    B01: 'Factura de crédito fiscal',
    B02: 'Factura de consumo',
    B03: 'Nota de débito',
    B04: 'Nota de crédito',
    B14: 'Régimen especial',
    B15: 'Comprobante gubernamental',
};

const documentTypeLabel = computed(() => {
    const code = String(props.invoice.document_type ?? '')
        .trim()
        .toUpperCase();

    return documentTypes[code] ?? props.invoice.document_type ?? '';
});

/** Plan y forma de cobro de cada línea, solo si dicen algo. */
function itemDetail(item: InvoiceItem): string {
    return [
        item.plan_name ? `Plan ${item.plan_name}` : '',
        cycleLabel(item.billing_cycle),
    ]
        .filter(Boolean)
        .join(' · ');
}

function printInvoice(): void {
    window.print();
}
</script>

<template>
    <Head :title="`Factura ${invoice.number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            class="invoice-page"
            :eyebrow="company.name"
            :title="`Factura ${invoice.number}`"
            :description="summary"
            :back="{ href: '/subscriber/invoices', label: 'Volver a facturas' }"
        >
            <template #actions>
                <StatusPill :tone="statusTone">{{ statusLabel }}</StatusPill>

                <button
                    type="button"
                    :class="panelButton.secondary"
                    @click="printInvoice"
                >
                    <Printer class="size-4" aria-hidden="true" />
                    Imprimir
                </button>

                <a
                    v-if="invoice.hosted_invoice_url"
                    :href="invoice.hosted_invoice_url"
                    target="_blank"
                    rel="noopener"
                    :class="panelButton.secondary"
                >
                    Abrir comprobante
                    <ExternalLink class="size-4" aria-hidden="true" />
                </a>

                <a
                    v-if="canPay"
                    :href="invoice.payment_url!"
                    target="_blank"
                    rel="noopener"
                    :class="panelButton.primary"
                >
                    Pagar {{ money(invoice.balance) }}
                </a>
            </template>

            <p
                v-if="owes && !canPay"
                role="status"
                class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-[15px] leading-6 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100 print:hidden"
            >
                Esta factura todavía no se puede pagar en línea. Si ya la
                pagaste o necesitas ayuda para pagarla,
                <Link
                    :href="SUPPORT_PATH"
                    class="font-semibold underline underline-offset-4"
                    >escríbenos</Link
                >.
            </p>

            <!-- El documento es papel: blanco también con el tema oscuro, para que se imprima igual que se ve. -->
            <article
                class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white text-slate-950 shadow-[0_1px_2px_rgba(15,23,42,0.04)] print:rounded-none print:border-0 print:shadow-none"
            >
                <header
                    class="flex flex-col gap-6 border-b border-slate-200 p-5 sm:flex-row sm:items-start sm:justify-between sm:p-8"
                >
                    <div>
                        <p
                            class="text-sm font-bold tracking-[0.2em] text-red-600"
                        >
                            LAUDA
                        </p>
                        <h2 class="mt-1 text-2xl font-bold tracking-tight">
                            Factura
                        </h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Servicios y soluciones digitales
                        </p>
                    </div>

                    <dl class="sm:text-right">
                        <dt class="text-sm font-semibold text-slate-600">
                            Número
                        </dt>
                        <dd class="text-lg font-bold break-all">
                            {{ invoice.number }}
                        </dd>
                        <dt class="sr-only">Estado</dt>
                        <dd class="mt-1 text-[15px] font-semibold">
                            {{ statusLabel }}
                        </dd>
                    </dl>
                </header>

                <section
                    class="grid gap-6 border-b border-slate-200 p-5 sm:p-8 md:grid-cols-2"
                >
                    <div>
                        <p class="text-sm font-semibold text-slate-600">
                            Facturado a
                        </p>
                        <p class="mt-1 text-lg font-bold break-words">
                            {{ customerName }}
                        </p>
                        <p
                            v-if="company.tax_id"
                            class="mt-1 text-[15px] text-slate-700"
                        >
                            RNC {{ company.tax_id }}
                        </p>
                        <p
                            v-if="company.country"
                            class="text-[15px] text-slate-700"
                        >
                            {{ company.country }}
                        </p>
                    </div>

                    <dl class="grid grid-cols-2 gap-5 md:text-right">
                        <div>
                            <dt class="text-sm font-semibold text-slate-600">
                                Fecha de emisión
                            </dt>
                            <dd class="mt-1 text-base font-semibold">
                                {{ dateLabel(invoice.issued_on) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm font-semibold text-slate-600">
                                Vence
                            </dt>
                            <dd class="mt-1 text-base font-semibold">
                                {{ dateLabel(invoice.due_on) }}
                            </dd>
                        </div>
                        <div
                            v-if="invoice.period_start || invoice.period_end"
                            class="col-span-2"
                        >
                            <dt class="text-sm font-semibold text-slate-600">
                                Período facturado
                            </dt>
                            <dd class="mt-1 text-base font-semibold">
                                Del {{ dateLabel(invoice.period_start) }} al
                                {{ dateLabel(invoice.period_end) }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="p-5 sm:p-8">
                    <!-- En pantallas anchas y al imprimir: tabla. -->
                    <table
                        class="hidden w-full border-collapse text-left text-[15px] sm:table print:table"
                    >
                        <thead>
                            <tr
                                class="border-b border-slate-300 text-sm text-slate-600"
                            >
                                <th scope="col" class="pr-4 pb-3 font-semibold">
                                    Concepto
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 pb-3 text-right font-semibold"
                                >
                                    Cantidad
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 pb-3 text-right font-semibold"
                                >
                                    Precio
                                </th>
                                <th
                                    scope="col"
                                    class="pb-3 pl-3 text-right font-semibold"
                                >
                                    Total
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in invoice.items"
                                :key="item.id"
                                class="border-b border-slate-200 align-top"
                            >
                                <th scope="row" class="py-4 pr-4 font-normal">
                                    <span class="block text-base font-semibold">
                                        {{ item.description }}
                                    </span>
                                    <span
                                        v-if="itemDetail(item)"
                                        class="mt-0.5 block text-sm text-slate-600"
                                    >
                                        {{ itemDetail(item) }}
                                    </span>
                                </th>
                                <td class="px-3 py-4 text-right tabular-nums">
                                    {{ item.quantity }}
                                </td>
                                <td
                                    class="px-3 py-4 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ money(item.unit_price) }}
                                </td>
                                <td
                                    class="py-4 pl-3 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ money(item.line_total) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- En el teléfono: una ficha por línea, sin deslizar de lado. -->
                    <ul
                        class="divide-y divide-slate-200 border-b border-slate-200 sm:hidden print:hidden"
                    >
                        <li
                            v-for="item in invoice.items"
                            :key="`m-${item.id}`"
                            class="py-4 first:pt-0"
                        >
                            <p class="text-base font-semibold break-words">
                                {{ item.description }}
                            </p>
                            <p
                                v-if="itemDetail(item)"
                                class="text-sm text-slate-600"
                            >
                                {{ itemDetail(item) }}
                            </p>
                            <p
                                class="mt-1 flex items-baseline justify-between gap-3 text-[15px]"
                            >
                                <span class="text-slate-700">
                                    {{ item.quantity }} ×
                                    {{ money(item.unit_price) }}
                                </span>
                                <span class="font-semibold tabular-nums">
                                    {{ money(item.line_total) }}
                                </span>
                            </p>
                        </li>
                    </ul>

                    <p
                        v-if="invoice.items.length === 0"
                        class="py-6 text-center text-[15px] text-slate-600"
                    >
                        Esta factura no tiene conceptos detallados.
                    </p>

                    <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_22rem]">
                        <div>
                            <div
                                v-if="hasFiscalData"
                                class="rounded-2xl border border-slate-200 bg-slate-50 p-5"
                            >
                                <p class="text-base font-semibold">
                                    Comprobante fiscal
                                </p>

                                <dl class="mt-3 grid gap-4 sm:grid-cols-2">
                                    <div v-if="documentTypeLabel">
                                        <dt class="text-sm text-slate-600">
                                            Tipo
                                        </dt>
                                        <dd class="text-[15px] font-semibold">
                                            {{ documentTypeLabel }}
                                        </dd>
                                    </div>
                                    <div v-if="invoice.fiscal_number">
                                        <dt class="text-sm text-slate-600">
                                            Número de comprobante (NCF)
                                        </dt>
                                        <dd
                                            class="text-[15px] font-semibold break-all"
                                        >
                                            {{ invoice.fiscal_number }}
                                        </dd>
                                    </div>
                                    <div v-if="invoice.security_code">
                                        <dt class="text-sm text-slate-600">
                                            Código de seguridad
                                        </dt>
                                        <dd
                                            class="text-[15px] font-semibold break-all"
                                        >
                                            {{ invoice.security_code }}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </div>

                        <!-- Fondo claro: los fondos oscuros no salen al imprimir. -->
                        <div
                            class="rounded-2xl border border-slate-200 bg-slate-50 p-5"
                        >
                            <dl class="space-y-2 text-[15px]">
                                <div
                                    class="flex items-baseline justify-between gap-4"
                                >
                                    <dt class="text-slate-700">Subtotal</dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ money(invoice.subtotal) }}
                                    </dd>
                                </div>
                                <div
                                    v-if="Number(invoice.discount_total) > 0"
                                    class="flex items-baseline justify-between gap-4"
                                >
                                    <dt class="text-slate-700">Descuento</dt>
                                    <dd class="font-semibold tabular-nums">
                                        − {{ money(invoice.discount_total) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-4"
                                >
                                    <dt class="text-slate-700">Impuestos</dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ money(invoice.tax_total) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-4 border-t border-slate-300 pt-3"
                                >
                                    <dt class="text-base font-semibold">
                                        Total
                                    </dt>
                                    <dd
                                        class="text-2xl font-bold tracking-tight tabular-nums"
                                    >
                                        {{ money(invoice.total) }}
                                    </dd>
                                </div>
                                <div
                                    v-if="Number(invoice.amount_paid) > 0"
                                    class="flex items-baseline justify-between gap-4"
                                >
                                    <dt class="text-slate-700">Pagado</dt>
                                    <dd
                                        class="font-semibold text-emerald-800 tabular-nums"
                                    >
                                        {{ money(invoice.amount_paid) }}
                                    </dd>
                                </div>
                            </dl>

                            <div
                                class="mt-4 rounded-xl border bg-white p-4"
                                :class="
                                    owes && status === 'overdue'
                                        ? 'border-red-300'
                                        : 'border-slate-200'
                                "
                            >
                                <p class="text-sm font-semibold text-slate-600">
                                    Balance pendiente
                                </p>
                                <p
                                    class="mt-0.5 text-2xl font-bold tracking-tight tabular-nums"
                                    :class="
                                        owes && status === 'overdue'
                                            ? 'text-red-700'
                                            : ''
                                    "
                                >
                                    {{ money(owes ? invoice.balance : 0) }}
                                </p>
                                <p
                                    v-if="!owes"
                                    class="mt-1 text-sm text-slate-600"
                                >
                                    {{
                                        status === 'void'
                                            ? 'Factura anulada: no hay nada que pagar.'
                                            : 'No debes nada de esta factura.'
                                    }}
                                </p>
                            </div>

                            <a
                                v-if="canPay"
                                :href="invoice.payment_url!"
                                target="_blank"
                                rel="noopener"
                                class="mt-4 w-full print:hidden"
                                :class="panelButton.primary"
                            >
                                Pagar {{ money(invoice.balance) }}
                            </a>
                        </div>
                    </div>
                </section>

                <footer
                    class="border-t border-slate-200 bg-slate-50 px-5 py-4 text-center text-sm text-slate-600 sm:px-8"
                >
                    Esta factura corresponde a servicios contratados a través de
                    LAUDA.
                </footer>
            </article>
        </PortalPage>
    </AppLayout>
</template>

<style>
@media print {
    @page {
        margin: 12mm;
    }

    body {
        background: white !important;
    }

    .invoice-page {
        background: white !important;
    }

    .invoice-page > div {
        padding: 0 !important;
    }

    /* Solo se imprime el documento, no el encabezado de la pantalla. */
    .invoice-page [data-portal-head] {
        display: none !important;
    }
}
</style>
