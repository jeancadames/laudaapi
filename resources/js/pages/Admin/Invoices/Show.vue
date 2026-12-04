<script setup lang="ts">
/**
 * Detalle de una factura (administración). Arriba, en una frase, cómo está y
 * cuánto falta por cobrar; después lo facturado, los pagos recibidos y los
 * datos fiscales del documento.
 */
import { Head, Link } from '@inertiajs/vue3';
import { Banknote, ExternalLink } from 'lucide-vue-next';
import { computed } from 'vue';
import DataList from '@/components/panel/DataList.vue';
import DataRow from '@/components/panel/DataRow.vue';
import EmptyState from '@/components/panel/EmptyState.vue';
import FactList, { type Fact } from '@/components/panel/FactList.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminDateTime, adminLabel, adminPillTone } from '@/lib/adminLabels';
import { fiscalDocumentName } from '@/lib/fiscalDocuments';
import { formatDay, formatMoney } from '@/lib/portalFormat';
import { dashboard } from '@/routes';
import invoices from '@/routes/admin/invoices';
import payments from '@/routes/admin/payments';
import type { BreadcrumbItem } from '@/types';

type InvoiceStatus = 'draft' | 'issued' | 'paid' | 'void' | 'overdue';

type InvoiceItemRow = {
    id: number;
    description: string;
    quantity: number;
    unit_price: string | number;
    line_total: string | number;
    service?: { id: number; title: string; slug: string } | null;
};

type PaymentRow = {
    id: number;
    method: string;
    currency: string;
    amount: string | number;
    paid_at: string | null;
    reference: string | null;
};

type CompanyRow = { id: number; name: string };

type InvoicePayload = {
    id: number;
    number: string;
    status: InvoiceStatus;
    currency: string;
    issued_on: string | null;
    due_on: string | null;
    subtotal: string | number;
    discount_total: string | number;
    tax_total: string | number;
    total: string | number;
    amount_paid: string | number;
    document_class: string | null;
    document_type: string | null;
    fiscal_number: string | null;
    security_code: string | null;
    provider: string | null;
    provider_invoice_id: string | null;
    hosted_invoice_url: string | null;
    payment_url: string | null;
    company: CompanyRow | null;
    items: InvoiceItemRow[];
    payments: PaymentRow[];
    created_at: string | null;
    updated_at: string | null;
};

const props = defineProps<{
    invoice: InvoicePayload;
    back: { href: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: dashboard().url },
    { title: 'Facturas', href: invoices.index().url },
    {
        title: props.invoice.number ?? 'Factura',
        href: invoices.show({ invoice: props.invoice.id }).url,
    },
];

const money = (value: string | number | null | undefined) =>
    formatMoney(value, props.invoice.currency);

const balance = computed(() => {
    const left =
        Number(props.invoice.total ?? 0) -
        Number(props.invoice.amount_paid ?? 0);

    return Number.isFinite(left) ? Math.max(0, left) : 0;
});

/** Vencida aunque el servidor todavía la tenga como «emitida». */
const isOverdue = computed(() => {
    const status = props.invoice.status;
    if (status === 'overdue') return true;
    if (status !== 'issued' || !props.invoice.due_on) return false;

    return Date.now() > new Date(`${props.invoice.due_on}T23:59:59`).getTime();
});

const status = computed(() =>
    isOverdue.value ? 'overdue' : props.invoice.status,
);

const summary = computed(() => {
    const left =
        balance.value > 0 ? ` Faltan ${money(balance.value)} por cobrar.` : '';

    switch (status.value) {
        case 'paid':
            return 'Pagada por completo.';
        case 'void':
            return 'Esta factura está anulada.';
        case 'draft':
            return 'Es un borrador: todavía no se ha emitido.';
        case 'overdue':
            return `${props.invoice.due_on ? `Venció el ${formatDay(props.invoice.due_on)}.` : 'Está vencida.'}${left}`;
        default:
            return `${props.invoice.due_on ? `Vence el ${formatDay(props.invoice.due_on)}.` : 'Emitida.'}${left}`;
    }
});

const hasDiscount = computed(() => Number(props.invoice.discount_total) > 0);

const paymentsUrl = computed(
    () =>
        payments.index(
            props.invoice.number
                ? { query: { search: props.invoice.number } }
                : undefined,
        ).url,
);

const paymentDetail = (p: PaymentRow) =>
    [adminLabel(p.method), p.reference ? `Referencia ${p.reference}` : null]
        .filter(Boolean)
        .join(' · ');

const documentFacts = computed<Fact[]>(() => {
    const type = fiscalDocumentName(props.invoice.document_type);
    const code = props.invoice.document_type;

    return [
        { label: 'Cliente', value: props.invoice.company?.name },
        {
            label: 'Emitida',
            value: props.invoice.issued_on
                ? formatDay(props.invoice.issued_on)
                : null,
        },
        {
            label: 'Vence',
            value: props.invoice.due_on
                ? formatDay(props.invoice.due_on)
                : null,
        },
        {
            label: 'Tipo de comprobante',
            value: type && code && type !== code ? `${type} (${code})` : type,
        },
        {
            label: 'Comprobante fiscal',
            value: props.invoice.fiscal_number,
            code: true,
        },
        {
            label: 'Código de seguridad',
            value: props.invoice.security_code,
            code: true,
        },
        { label: 'Pasarela de pago', value: props.invoice.provider },
        {
            label: 'Número en la pasarela',
            value: props.invoice.provider_invoice_id,
            code: true,
        },
        {
            label: 'Último cambio',
            value: props.invoice.updated_at
                ? adminDateTime(props.invoice.updated_at)
                : null,
        },
    ];
});
</script>

<template>
    <Head :title="`Factura ${props.invoice.number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.invoice.company?.name ?? 'Factura'"
            :title="`Factura ${props.invoice.number}`"
            :description="summary"
            :back="{
                href: props.back?.href ?? '/admin/invoices',
                label: 'Facturas',
            }"
        >
            <template #actions>
                <StatusPill :tone="adminPillTone(status)">
                    {{ adminLabel(status) }}
                </StatusPill>
                <a
                    v-if="props.invoice.hosted_invoice_url"
                    :href="props.invoice.hosted_invoice_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    :class="panelButton.secondary"
                >
                    Abrir comprobante
                    <ExternalLink class="size-4" aria-hidden="true" />
                </a>
                <a
                    v-if="props.invoice.payment_url"
                    :href="props.invoice.payment_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    :class="panelButton.secondary"
                >
                    Abrir enlace de pago
                    <ExternalLink class="size-4" aria-hidden="true" />
                </a>
            </template>

            <dl
                class="grid gap-px overflow-hidden rounded-2xl border border-slate-200/80 bg-slate-200 shadow-[0_1px_2px_rgba(15,23,42,0.04)] sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-800"
            >
                <div class="bg-white p-5 dark:bg-slate-950">
                    <dt class="text-sm text-slate-600 dark:text-slate-400">
                        Total de la factura
                    </dt>
                    <dd
                        class="mt-1 text-xl font-bold text-slate-950 tabular-nums dark:text-white"
                    >
                        {{ money(props.invoice.total) }}
                    </dd>
                </div>
                <div class="bg-white p-5 dark:bg-slate-950">
                    <dt class="text-sm text-slate-600 dark:text-slate-400">
                        Cobrado
                    </dt>
                    <dd
                        class="mt-1 text-xl font-bold text-slate-950 tabular-nums dark:text-white"
                    >
                        {{ money(props.invoice.amount_paid) }}
                    </dd>
                </div>
                <div class="bg-white p-5 dark:bg-slate-950">
                    <dt class="text-sm text-slate-600 dark:text-slate-400">
                        Por cobrar
                    </dt>
                    <dd
                        class="mt-1 text-xl font-bold tabular-nums"
                        :class="
                            status === 'overdue' && balance > 0
                                ? 'text-red-700 dark:text-red-400'
                                : 'text-slate-950 dark:text-white'
                        "
                    >
                        {{ money(balance) }}
                    </dd>
                </div>
            </dl>

            <PortalSection
                heading-id="invoice-items"
                title="Lo facturado"
                :count="props.invoice.items.length || null"
            >
                <div :class="panelCard">
                    <p
                        v-if="props.invoice.items.length === 0"
                        class="p-5 text-[15px] text-slate-700 dark:text-slate-300"
                    >
                        Esta factura no tiene líneas.
                    </p>

                    <template v-else>
                        <!-- En pantallas anchas: tabla. -->
                        <table
                            class="hidden w-full border-collapse text-left text-[15px] sm:table"
                        >
                            <thead>
                                <tr
                                    class="border-b border-slate-200 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400"
                                >
                                    <th
                                        scope="col"
                                        class="px-5 py-3 font-semibold"
                                    >
                                        Concepto
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-3 text-right font-semibold"
                                    >
                                        Cantidad
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-3 text-right font-semibold"
                                    >
                                        Precio
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-5 py-3 text-right font-semibold"
                                    >
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in props.invoice.items"
                                    :key="item.id"
                                    class="border-b border-slate-200/80 align-top last:border-b-0 dark:border-slate-800"
                                >
                                    <th
                                        scope="row"
                                        class="px-5 py-4 font-normal"
                                    >
                                        <span
                                            class="block font-semibold text-slate-950 dark:text-white"
                                        >
                                            {{ item.description }}
                                        </span>
                                        <span
                                            v-if="item.service?.title"
                                            class="mt-0.5 block text-sm text-slate-600 dark:text-slate-400"
                                        >
                                            {{ item.service.title }}
                                        </span>
                                    </th>
                                    <td
                                        class="px-3 py-4 text-right text-slate-900 tabular-nums dark:text-slate-100"
                                    >
                                        {{ item.quantity }}
                                    </td>
                                    <td
                                        class="px-3 py-4 text-right text-slate-900 tabular-nums dark:text-slate-100"
                                    >
                                        {{ money(item.unit_price) }}
                                    </td>
                                    <td
                                        class="px-5 py-4 text-right font-semibold text-slate-950 tabular-nums dark:text-white"
                                    >
                                        {{ money(item.line_total) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- En el teléfono: una ficha por línea. -->
                        <ul
                            class="divide-y divide-slate-200/80 sm:hidden dark:divide-slate-800"
                        >
                            <li
                                v-for="item in props.invoice.items"
                                :key="item.id"
                                class="px-4 py-4"
                            >
                                <p
                                    class="text-base font-semibold text-slate-950 dark:text-white"
                                >
                                    {{ item.description }}
                                </p>
                                <p
                                    v-if="item.service?.title"
                                    class="text-sm text-slate-600 dark:text-slate-400"
                                >
                                    {{ item.service.title }}
                                </p>
                                <p
                                    class="mt-2 flex items-baseline justify-between gap-3 text-[15px] text-slate-700 dark:text-slate-300"
                                >
                                    <span class="tabular-nums">
                                        {{ item.quantity }} ×
                                        {{ money(item.unit_price) }}
                                    </span>
                                    <strong
                                        class="font-bold text-slate-950 tabular-nums dark:text-white"
                                    >
                                        {{ money(item.line_total) }}
                                    </strong>
                                </p>
                            </li>
                        </ul>

                        <dl
                            class="ml-auto grid w-full gap-1.5 border-t border-slate-200 px-4 py-4 text-[15px] sm:max-w-xs sm:px-5 dark:border-slate-800"
                        >
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-600 dark:text-slate-400">
                                    Subtotal
                                </dt>
                                <dd
                                    class="text-slate-900 tabular-nums dark:text-slate-100"
                                >
                                    {{ money(props.invoice.subtotal) }}
                                </dd>
                            </div>
                            <div
                                v-if="hasDiscount"
                                class="flex justify-between gap-4"
                            >
                                <dt class="text-slate-600 dark:text-slate-400">
                                    Descuento
                                </dt>
                                <dd
                                    class="text-slate-900 tabular-nums dark:text-slate-100"
                                >
                                    −{{ money(props.invoice.discount_total) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-600 dark:text-slate-400">
                                    Impuestos
                                </dt>
                                <dd
                                    class="text-slate-900 tabular-nums dark:text-slate-100"
                                >
                                    {{ money(props.invoice.tax_total) }}
                                </dd>
                            </div>
                            <div
                                class="mt-1 flex justify-between gap-4 border-t border-slate-200 pt-2 text-base font-bold text-slate-950 dark:border-slate-800 dark:text-white"
                            >
                                <dt>Total</dt>
                                <dd class="tabular-nums">
                                    {{ money(props.invoice.total) }}
                                </dd>
                            </div>
                        </dl>
                    </template>
                </div>
            </PortalSection>

            <PortalSection
                heading-id="invoice-payments"
                title="Pagos recibidos"
                :count="props.invoice.payments.length || null"
            >
                <template v-if="props.invoice.payments.length" #aside>
                    <Link
                        :href="paymentsUrl"
                        class="inline-flex min-h-10 items-center rounded-md text-sm font-semibold text-slate-800 underline decoration-slate-400 underline-offset-4 hover:decoration-slate-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-500 dark:text-slate-200"
                    >
                        Buscarlos en Pagos
                    </Link>
                </template>

                <EmptyState
                    v-if="props.invoice.payments.length === 0"
                    :icon="Banknote"
                    title="Aún no hay pagos de esta factura"
                    text="Cuando el cliente pague, el pago aparecerá aquí."
                />
                <DataList v-else>
                    <DataRow
                        v-for="p in props.invoice.payments"
                        :key="p.id"
                        :href="`/admin/payments/${p.id}`"
                    >
                        <template #title>
                            {{ formatMoney(p.amount, p.currency) }}
                        </template>
                        <template #meta>{{ paymentDetail(p) }}</template>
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
                            <StatusPill :tone="p.paid_at ? 'good' : 'waiting'">
                                {{ p.paid_at ? 'Recibido' : 'Sin confirmar' }}
                            </StatusPill>
                        </template>
                    </DataRow>
                </DataList>
            </PortalSection>

            <div class="max-w-3xl">
                <FactList title="Datos de la factura" :facts="documentFacts" />
            </div>
        </PortalPage>
    </AppLayout>
</template>
